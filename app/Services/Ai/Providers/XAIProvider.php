<?php

namespace App\Services\Ai\Providers;

use App\Model\User;
use App\Services\Ai\Concerns\HandlesAiErrors;
use App\Services\Ai\Contracts\ImageGenerationProvider;
use App\Services\Ai\Contracts\MediaGenerationProvider;
use App\Services\Ai\Contracts\TextGenerationProvider;
use App\Services\Ai\Data\AiImageRequest;
use App\Services\Ai\Data\AiImageResponse;
use App\Services\Ai\Data\AiMediaProviderResult;
use App\Services\Ai\Data\AiTextRequest;
use App\Services\Ai\Data\AiTextResponse;
use App\Services\Ai\Exceptions\AiMediaProviderException;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Log;

class XAIProvider implements TextGenerationProvider, ImageGenerationProvider, MediaGenerationProvider
{
    use HandlesAiErrors;

    /** Submit once; the caller persists this operation ID before doing any further work. */
    public function submitMedia(string $type, string $model, string $prompt, array $options, ?string $referenceImage = null): string
    {
        if (!in_array($type, ['image', 'video'], true)
            || !array_key_exists($model, (array) config('ai.media_models.'.$type, []))) {
            throw new AiMediaProviderException('unsupported_model', true);
        }
        $ratio = $options['aspect_ratio'] ?? '1:1';
        if (!in_array($ratio, ['1:1', '16:9', '9:16'], true)) {
            throw new AiMediaProviderException('invalid_options', true);
        }
        if ($referenceImage !== null && !preg_match('~\Adata:image/(?:jpeg|png|webp);base64,[a-zA-Z0-9+/=]+\z~', $referenceImage)) {
            throw new AiMediaProviderException('invalid_reference', true);
        }

        $payload = ['model' => $model, 'prompt' => $prompt, 'aspect_ratio' => $ratio];
        if ($type === 'image') {
            $path = $referenceImage !== null ? '/images/edits' : '/images/generations';
            $payload += ['n' => 1, 'response_format' => 'url', 'deferred' => true];
            if ($referenceImage !== null) {
                $payload['image'] = ['url' => $referenceImage, 'type' => 'image_url'];
            }
        } else {
            $duration = $options['duration'] ?? 5;
            if (!in_array($duration, [5, 10], true)) {
                throw new AiMediaProviderException('invalid_options', true);
            }
            $path = '/videos/generations';
            $payload += ['duration' => $duration, 'resolution' => '720p'];
            if ($referenceImage !== null) $payload['image'] = ['url' => $referenceImage];
        }

        [$json] = $this->mediaRequest('POST', $path, $payload, true);
        $id = $json['request_id'] ?? null;
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9_-]{1,191}\z/', $id)) {
            // An accepted request with a lost/malformed ID must not be automatically submitted again.
            throw new AiMediaProviderException('invalid_provider_response');
        }

        return $id;
    }

    public function pollMedia(string $type, string $requestId): AiMediaProviderResult
    {
        if (!in_array($type, ['image', 'video'], true) || !preg_match('/\A[a-zA-Z0-9_-]{1,191}\z/', $requestId)) {
            throw new AiMediaProviderException('invalid_provider_request');
        }
        [$json, $httpStatus] = $this->mediaRequest('GET', '/'.($type === 'image' ? 'images' : 'videos').'/'.rawurlencode($requestId));
        $status = $json['status'] ?? null;
        if ($httpStatus === 202 || $status === 'pending') return new AiMediaProviderResult('pending');
        if ($status === 'expired') return new AiMediaProviderResult('expired', errorCode: 'provider_expired');
        if ($status === 'failed') {
            return new AiMediaProviderResult('failed', errorCode: $this->mediaFailureCode($json));
        }
        if ($status !== 'done') throw new AiMediaProviderException('invalid_provider_response');

        $output = $type === 'image' ? data_get($json, 'data.0') : ($json['video'] ?? null);
        if (!is_array($output)) throw new AiMediaProviderException('invalid_provider_response');
        if (($output['respect_moderation'] ?? true) === false) {
            return new AiMediaProviderResult('failed', errorCode: 'provider_refused');
        }
        $url = $output['url'] ?? null;
        if (!is_string($url) || $url === '' || strlen($url) > 8192) {
            throw new AiMediaProviderException('invalid_provider_response');
        }

        // The importer separately validates the download URL and the actual file bytes.
        return new AiMediaProviderResult('ready', $url);
    }

    private function mediaRequest(string $method, string $path, ?array $payload = null, bool $submitting = false): array
    {
        if (!filled(getSetting('ai.xai_api_key'))) {
            throw new AiMediaProviderException('provider_not_configured', $submitting);
        }
        try {
            $options = [
                'headers' => $this->headers(), 'timeout' => 15, 'connect_timeout' => 5,
                'read_timeout' => 10, 'stream' => true,
                'allow_redirects' => false, 'http_errors' => false,
            ];
            if ($payload !== null) $options['json'] = $payload;
            $response = $this->client()->request($method, $this->baseUrl().$path, $options);
        } catch (\Throwable) {
            // A network failure does not prove the provider declined a billable submission.
            throw new AiMediaProviderException('provider_unavailable');
        }

        $httpStatus = $response->getStatusCode();
        if ($httpStatus >= 400) {
            $code = match ($httpStatus) {
                401, 402, 403 => 'provider_access_denied',
                404 => 'provider_not_found',
                429 => 'provider_rate_limited',
                400, 413, 415, 422 => 'provider_rejected',
                default => 'provider_unavailable',
            };
            $rejected = $submitting && in_array($httpStatus, [400, 401, 402, 403, 404, 413, 415, 422, 429], true);
            throw new AiMediaProviderException($code, $rejected);
        }
        if ($httpStatus < 200 || $httpStatus >= 300) throw new AiMediaProviderException('invalid_provider_response');

        $stream = $response->getBody();
        try {
            $body = Utils::copyToString($stream, 65537);
        } catch (\Throwable) {
            throw new AiMediaProviderException('provider_unavailable');
        } finally {
            $stream->close();
        }
        $json = strlen($body) <= 65536 ? json_decode($body, true) : null;
        if (!is_array($json)) throw new AiMediaProviderException('invalid_provider_response');

        return [$json, $httpStatus];
    }

    private function mediaFailureCode(array $json): string
    {
        $code = data_get($json, 'error.code');
        return is_string($code) && preg_match('/moderation|safety|content_policy/', $code)
            ? 'provider_refused'
            : 'provider_failed';
    }

    public function generateText(AiTextRequest $request, ?User $user = null): AiTextResponse
    {
        $model = $request->model ?: (string) getSetting('ai.text_model');
        // Grok 4 and later reason before answering, except their "-non-reasoning" variants.
        $reasons = preg_match('/\Agrok-(\d+)/', $model, $match) === 1 && (int) $match[1] >= 4 && !str_contains($model, 'non-reasoning');

        try {
            $response = $this->client()->post($this->baseUrl().'/chat/completions', [
                'headers' => $this->headers(),
                'json' => array_filter([
                    'model' => $model,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $request->prompt,
                        ],
                    ],
                    'max_tokens' => $request->maxTokensFor($reasons),
                ], fn ($value) => $value !== null),
            ]);

            $json = json_decode((string) $response->getBody(), true);

            return new AiTextResponse(
                text: trim((string) data_get($json, 'choices.0.message.content', '')),
                raw: $json,
            );
        } catch (\Throwable $e) {
            Log::channel('ai')->error('xAI text generation failed', [
                'provider' => 'xai',
                'model' => $model,
                'feature' => 'text_generation',
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                $this->toPublicErrorMessage('text_generation', $e->getMessage()),
                previous: $e,
            );
        }
    }

    public function generateImage(AiImageRequest $request, ?User $user = null): AiImageResponse
    {
        $model = $request->model ?: (string) getSetting('ai.image_model');

        try {
            $response = $this->client()->post($this->baseUrl().'/images/generations', [
                'headers' => $this->headers(),
                'json' => array_filter([
                    'model' => $model,
                    'prompt' => $request->prompt,
                    'n' => 1,
                    'aspect_ratio' => $this->mapAspectRatio($request->size),
                ], fn ($value) => $value !== null),
            ]);

            $json = json_decode((string) $response->getBody(), true);

            $b64 = data_get($json, 'data.0.b64_json');
            $url = data_get($json, 'data.0.url');

            if (is_string($b64) && $b64 !== '') {
                return new AiImageResponse(base64: $b64, raw: $json);
            }

            if (is_string($url) && $url !== '') {
                $imageResponse = $this->client()->get($url, [
                    'headers' => [
                        'Accept' => 'image/*',
                    ],
                ]);

                $bytes = (string) $imageResponse->getBody();

                return new AiImageResponse(
                    base64: base64_encode($bytes),
                    raw: $json,
                );
            }

            Log::channel('ai')->warning('xAI image generation returned no usable image payload', [
                'provider' => 'xai',
                'model' => $model,
                'feature' => 'image_generation',
                'raw' => $json,
            ]);

            throw new \RuntimeException(
                __('Image generation failed. Please try again.')
            );
        } catch (\Throwable $e) {
            Log::channel('ai')->error('xAI image generation failed', [
                'provider' => 'xai',
                'model' => $model,
                'feature' => 'image_generation',
                'error' => $e->getMessage(),
            ]);

            throw new \RuntimeException(
                $this->toPublicErrorMessage('image_generation', $e->getMessage()),
                previous: $e,
            );
        }
    }

    protected function mapAspectRatio(?string $size): ?string
    {
        return match ($size) {
            '1024x1024' => '1:1',
            '1792x1024' => '16:9',
            '1024x1792' => '9:16',
            default => null,
        };
    }

    public function listTextModels(): array
    {
        try {
            $response = $this->client()->get($this->baseUrl().'/language-models', [
                'headers' => $this->headers(),
            ]);

            $json = json_decode((string) $response->getBody(), true);

            return collect((array) data_get($json, 'models', []))
                ->mapWithKeys(function (array $item): array {
                    $id = (string) ($item['model_id'] ?? $item['id'] ?? '');
                    $label = (string) ($item['name'] ?? $item['model_id'] ?? $item['id'] ?? '');

                    return $id !== '' ? [$id => $label] : [];
                })
                ->all();
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('xAI text model listing failed', [
                'provider' => 'xai',
                'base_url' => $this->baseUrl(),
                'error' => $e->getMessage(),
            ]);

            return (array) config('ai.providers.xai.fallback_text_models', []);
        }
    }

    public function listImageModels(): array
    {
        try {
            $response = $this->client()->get($this->baseUrl().'/image-generation-models', [
                'headers' => $this->headers(),
            ]);

            $json = json_decode((string) $response->getBody(), true);

            return collect((array) data_get($json, 'models', []))
                ->mapWithKeys(function (array $item): array {
                    $id = (string) ($item['model_id'] ?? $item['id'] ?? '');
                    $label = (string) ($item['name'] ?? $item['model_id'] ?? $item['id'] ?? '');

                    return $id !== '' ? [$id => $label] : [];
                })
                ->all();
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('xAI image model listing failed', [
                'provider' => 'xai',
                'base_url' => $this->baseUrl(),
                'error' => $e->getMessage(),
            ]);

            return (array) config('ai.providers.xai.fallback_image_models', []);
        }
    }

    protected function baseUrl(): string
    {
        return rtrim((string) (getSetting('ai.xai_base_url') ?: 'https://api.x.ai/v1'), '/');
    }

    protected function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.(string) getSetting('ai.xai_api_key'),
            'Content-Type' => 'application/json',
        ];
    }

    protected function client(): Client
    {
        return new Client([
            'timeout' => 120,
            'connect_timeout' => 15,
        ]);
    }
}
