<?php

namespace App\Services;

use App\Model\Stream;
use App\Model\User;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\StreamsServiceProvider;
use Pusher\Pusher;

/**
 * The realtime (Pusher/Soketi) channels of the site and who may subscribe to each.
 *
 * Every channel that carries user data is private or presence, and every authorization
 * endpoint signs a channel only through sign(). A name that is not listed here is refused,
 * so adding a channel means adding its rule to canJoin().
 */
class RealtimeChannels
{
    public const ONLINE_USERS = 'presence-global';

    /**
     * A user's own notifications (new messages, tips, video processing).
     */
    public static function notifications(int $userId): string
    {
        return 'private-user-notifications-'.$userId;
    }

    /**
     * Whether the signed-in $user may subscribe to $channel.
     */
    public function canJoin(User $user, string $channel): bool
    {
        if ($channel === self::ONLINE_USERS) {
            return true;
        }
        if (preg_match('/^private-user-notifications-(\d+)$/D', $channel, $match)) {
            return (int) $match[1] === (int) $user->id;
        }
        // A conversation: only its two participants.
        if (preg_match('/^private-chat-channel-(\d+)-(\d+)$/D', $channel, $match)) {
            return in_array((int) $user->id, [(int) $match[1], (int) $match[2]], true);
        }
        if (preg_match('/^(private-stream-chat-channel|presence-stream)-(\d+)$/D', $channel, $match)) {
            $stream = Stream::query()->find((int) $match[2]);
            if (!$stream || GenericHelperServiceProvider::isBlockedViewer($user, (int) $stream->user_id)) {
                return false;
            }

            // The viewer count includes people on the stream page; the chat needs access to the stream.
            return $match[1] === 'presence-stream' || StreamsServiceProvider::hasViewerAccess($stream);
        }

        return false;
    }

    /**
     * The entry an authorization endpoint returns for one channel, in the format the
     * batched client authorizer reads: the signature, or a 403 the client treats as refused.
     *
     * @return array{status: int, data: mixed}
     */
    public function sign(Pusher $pusher, User $user, string $channel, string $socketId): array
    {
        if (!$this->canJoin($user, $channel)) {
            return ['status' => 403, 'data' => ['errors' => ['Not authorized']]];
        }
        $signature = str_starts_with($channel, 'presence-')
            ? $pusher->presence_auth($channel, $socketId, (string) $user->id, [])
            : $pusher->socket_auth($channel, $socketId);

        return ['status' => 200, 'data' => json_decode($signature, true)];
    }
}
