<?php

namespace App\Services\Ai;

use App\Model\AiMediaGeneration;
use App\Model\Attachment;
use App\Model\AttachmentTranscoding;
use App\Providers\AttachmentServiceProvider;
use App\Services\Media\AttachmentEligibility;
use App\Services\Media\FileAttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AiMediaFileImporter
{
    public function __construct(protected AttachmentEligibility $eligibility)
    {
    }

    public function reference(int $ownerId, string $id): Attachment
    {
        $asset = Attachment::query()->where('user_id', $ownerId)->whereKey($id)->with('transcoding')->first();
        if (!$asset || !$asset->vaulted_at || $asset->vault_archived_at || FileAttachmentService::isFile($asset)
            || $this->eligibility->isProtected($asset) || $asset->attachmentType !== 'image'
            || ($asset->transcoding && $asset->transcoding->status !== AttachmentTranscoding::STATUS_COMPLETED)) {
            throw ValidationException::withMessages(['reference_id' => __('Choose an available image from your own media.')]);
        }

        return $asset;
    }

    public function referenceFingerprint(Attachment $asset): string
    {
        return hash('sha256', json_encode([
            $asset->id, $asset->user_id, $asset->driver, $asset->filename, $asset->type,
            $asset->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR));
    }

    public function referenceData(AiMediaGeneration $generation): ?string
    {
        if (empty($generation->options['has_reference'])) return null;
        if (!$generation->reference_id) throw new RuntimeException('reference_unavailable');
        $asset = $this->reference((int) $generation->user_id, $generation->reference_id);
        if (!hash_equals((string) $generation->reference_fingerprint, $this->referenceFingerprint($asset))) {
            throw new RuntimeException('reference_unavailable');
        }

        $disk = Storage::disk(AttachmentServiceProvider::getStorageProviderName($asset->driver));
        $stream = $disk->readStream($asset->filename);
        if (!is_resource($stream)) throw new RuntimeException('reference_unavailable');
        try {
            $bytes = stream_get_contents($stream, AiMediaConfiguration::REFERENCE_MAX_BYTES + 1);
        } finally {
            fclose($stream);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (strlen($bytes) > AiMediaConfiguration::REFERENCE_MAX_BYTES || !$this->validImage($bytes, $mime)) {
            throw new RuntimeException('reference_unavailable');
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public function import(AiMediaGeneration $generation): Attachment
    {
        if (!empty($generation->options['output_imported']) && !$generation->attachment_id) {
            throw new RuntimeException('output_deleted');
        }
        $id = $generation->options['output_id'] ?? null;
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new RuntimeException('import_failed');
        if ($existing = Attachment::query()->find($id)) {
            if ((int) $existing->user_id !== (int) $generation->user_id || !$existing->vaulted_at
                || $existing->attachmentType !== $generation->type
                || FileAttachmentService::isFile($existing) || $this->eligibility->isProtected($existing)) {
                throw new RuntimeException('import_failed');
            }

            return $existing;
        }

        $path = $this->download((string) $generation->result_url, $generation->type);
        try {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            if ($generation->type === 'image') {
                if (!$this->validImage(file_get_contents($path), $mime)) throw new RuntimeException('invalid_output');
                $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
            } else {
                if ($mime !== 'video/mp4') throw new RuntimeException('invalid_output');
                $extension = 'mp4';
            }
            $file = new UploadedFile($path, 'generated.'.$extension, $mime, null, true);

            return AttachmentServiceProvider::createAttachment(
                $file,
                'vault/'.($generation->type === 'image' ? 'images' : 'videos'),
                true,
                true,
                true,
                (int) $generation->user_id,
                true,
                $id,
                function (Attachment $asset) use ($generation): void {
                    // Link the result in the attachment's creation transaction. A crash or
                    // deletion must not leave an unlinked result that can be generated again.
                    $row = AiMediaGeneration::query()->whereKey($generation->id)->lockForUpdate()->first();
                    if (!$row || !$generation->lease_token || $row->lease_token !== $generation->lease_token
                        || $row->status !== AiMediaGeneration::STATUS_IMPORTING) {
                        throw new RuntimeException('import_interrupted');
                    }
                    $options = $row->options;
                    $options['output_imported'] = true;
                    $row->fill(['attachment_id' => $asset->id, 'options' => $options])->save();
                },
            );
        } finally {
            @unlink($path);
        }
    }

    public function download(string $url, string $type): string
    {
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https'
            || !in_array(strtolower($parts['host'] ?? ''), ['imgen.x.ai', 'vidgen.x.ai', 'files-cdn.x.ai'], true)
            || isset($parts['user']) || isset($parts['pass']) || (($parts['port'] ?? 443) !== 443)) {
            throw new RuntimeException('invalid_output_url');
        }
        $limit = min($type === 'image' ? 20 : 100, max(1, (int) getSetting('media.max_file_upload_size', 40))) * 1048576;
        $path = tempnam(sys_get_temp_dir(), 'fans-ai-');
        if ($path === false) throw new RuntimeException('download_failed');
        $destination = null;
        $body = null;
        try {
            $response = Http::timeout(20)->connectTimeout(5)->withoutRedirecting()->withOptions(['stream' => true])->get($url);
            if (!$response->successful() || (int) $response->header('Content-Length') > $limit) {
                throw new RuntimeException('download_failed');
            }
            $body = $response->toPsrResponse()->getBody();
            $destination = fopen($path, 'wb');
            if ($destination === false) throw new RuntimeException('download_failed');
            $size = 0;
            $started = microtime(true);
            while (true) {
                $chunk = $body->read(65536);
                $finished = $body->eof();
                $size += strlen($chunk);
                if ($size > $limit || microtime(true) - $started > 20 || ($chunk === '' && !$finished)) {
                    throw new RuntimeException('download_failed');
                }
                if (fwrite($destination, $chunk) !== strlen($chunk)) throw new RuntimeException('download_failed');
                if ($finished) break;
            }
            if ($size === 0) throw new RuntimeException('download_failed');

            return $path;
        } catch (Throwable) {
            if (is_resource($destination)) fclose($destination);
            @unlink($path);
            throw new RuntimeException('download_failed');
        } finally {
            if (is_resource($destination)) fclose($destination);
            $body?->close();
        }
    }

    private function validImage(string $bytes, string $mime): bool
    {
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return false;
        $dimensions = @getimagesizefromstring($bytes);

        return $dimensions && $dimensions[0] > 0 && $dimensions[1] > 0
            && $dimensions[0] * $dimensions[1] <= 24000000;
    }
}
