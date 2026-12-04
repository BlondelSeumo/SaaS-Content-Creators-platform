<?php

namespace App\Services;

use App\Http\Controllers\MessengerController;
use App\Model\Notification;
use App\Model\Post;
use App\Model\Stream;
use App\Model\Transaction;
use App\Model\User;
use App\Model\UserMessage;
use App\Providers\GenericHelperServiceProvider;
use App\Providers\PaymentsServiceProvider;
use App\Providers\PostsHelperServiceProvider;
use App\Providers\SettingsServiceProvider;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns a notification into what one row of the notifications list shows: the place it opens,
 * its icon, the sender, what happened and an optional excerpt.
 */
class NotificationPresenter
{
    private const ICONS = [
        Notification::NEW_TIP => 'gift',
        Notification::NEW_REACTION => 'heart',
        Notification::NEW_COMMENT => 'chatbubble-ellipses',
        Notification::COMMENT_REPLY => 'chatbubble-ellipses',
        Notification::NEW_SUBSCRIPTION => 'person-add',
        Notification::WITHDRAWAL_ACTION => 'cash',
        Notification::NEW_MESSAGE => 'chatbubble',
        Notification::EXPIRING_STREAM => 'videocam',
        Notification::PPV_UNLOCK => 'lock-open',
        Notification::MENTION => 'at',
    ];

    /** Notifications the site sends; they show the type icon in place of a member's avatar. */
    private const SYSTEM_TYPES = [Notification::WITHDRAWAL_ACTION, Notification::EXPIRING_STREAM];

    /**
     * @return array{unread: bool, url: ?string, icon: string, avatar: ?string, name: ?string, profileUrl: ?string, text: string, excerpt: ?string, time: string, date: ?string}
     */
    public function present(Notification $notification, int $viewerId, bool $renewal = false): array
    {
        $fromSite = in_array($notification->type, self::SYSTEM_TYPES, true);
        $sender = $fromSite ? null : $this->sender($notification);
        $profileUrl = $sender ? route('profile', ['username' => $sender->username]) : null;
        // The list shows one row per sender for messages, carrying how many are still unread.
        $newMessages = $notification->type === Notification::NEW_MESSAGE ? (int) $notification->getAttribute('unread_messages') : 0;

        return [
            'unread' => !$notification->read || $newMessages > 0,
            'url' => $this->url($notification, $sender) ?? $profileUrl,
            'icon' => $renewal ? 'refresh' : (self::ICONS[$notification->type] ?? 'notifications'),
            'avatar' => $sender?->avatar,
            'name' => $fromSite ? null : ($sender->name ?? __('Someone')),
            'profileUrl' => $profileUrl,
            'text' => match (true) {
                $renewal => $this->line('Renewed their subscription'),
                $newMessages > 1 => $this->line('Sent you :count new messages', ['count' => (string) $newMessages]),
                default => $this->text($notification),
            },
            'excerpt' => $this->excerpt($notification, $viewerId),
            'time' => Carbon::parse($notification->created_at)->diffForHumans(),
            'date' => GenericHelperServiceProvider::userDate($notification->created_at, $viewerId)?->toDayDateTimeString(),
        ];
    }

    /**
     * The subscription notifications that follow an earlier one for the same subscription. Some payment
     * providers notify on every renewal with the same type as the first payment.
     *
     * @param Collection<int, Notification> $notifications
     * @return list<string> notification IDs
     */
    public function renewalIds(Collection $notifications): array
    {
        $subscriptions = $notifications->where('type', Notification::NEW_SUBSCRIPTION)->whereNotNull('subscription_id');
        if ($subscriptions->isEmpty()) {
            return [];
        }
        $firstNotices = Notification::query()
            ->where('type', Notification::NEW_SUBSCRIPTION)
            ->whereIn('subscription_id', $subscriptions->pluck('subscription_id')->unique())
            ->groupBy('subscription_id')
            ->selectRaw('subscription_id, MIN(created_at) as first_at')
            ->pluck('first_at', 'subscription_id');

        return $subscriptions
            ->filter(fn (Notification $notification): bool => Carbon::parse($notification->created_at)->gt($firstNotices[$notification->subscription_id]))
            ->pluck('id')->values()->all();
    }

    private function sender(Notification $notification): ?User
    {
        if ($notification->type === Notification::NEW_TIP) {
            return $notification->transaction->sender ?? $notification->fromUser;
        }

        return $notification->fromUser;
    }

    /** The place the row opens; null falls back to the sender's profile. */
    private function url(Notification $notification, ?User $sender): ?string
    {
        if ($notification->reel_id) {
            return route('reels.get', ['reel_id' => $notification->reel_id]);
        }

        return match ($notification->type) {
            Notification::NEW_REACTION, Notification::NEW_COMMENT, Notification::COMMENT_REPLY, Notification::MENTION => $this->postUrl(
                $notification->post ?? $notification->postComment?->post,
                $notification->post_comment_id
            ),
            Notification::NEW_MESSAGE => $this->conversationUrl($sender, $notification->user_message_id),
            Notification::NEW_TIP => $this->tipUrl($notification->transaction, $sender),
            Notification::PPV_UNLOCK => $this->postUrl($notification->post)
                ?? $this->streamUrl($notification->stream)
                ?? ($notification->user_message_id ? $this->conversationUrl($sender, $notification->user_message_id) : null),
            Notification::WITHDRAWAL_ACTION => route('my.settings', ['type' => 'wallet']),
            Notification::EXPIRING_STREAM => route('my.streams.get'),
            default => null,
        };
    }

    private function tipUrl(?Transaction $transaction, ?User $sender): ?string
    {
        if ($transaction?->type === Transaction::CHAT_TIP_TYPE) {
            return $this->conversationUrl($sender);
        }

        return $this->postUrl($transaction?->post) ?? $this->streamUrl($transaction?->stream);
    }

    private function postUrl(?Post $post, ?int $commentId = null): ?string
    {
        if (!$post?->user) {
            return null;
        }

        $parameters = ['post_id' => $post->id, 'username' => $post->user->username];

        return $commentId
            ? route('posts.get', $parameters + ['comment' => $commentId]).'#comment-'.$commentId
            : route('posts.get', $parameters);
    }

    private function streamUrl(?Stream $stream): ?string
    {
        return $stream ? route('public.stream.get', ['streamID' => $stream->id, 'slug' => $stream->slug]) : null;
    }

    private function conversationUrl(?User $sender, ?int $messageId = null): ?string
    {
        if (!$sender) {
            return null;
        }

        return route('my.messenger.get', array_filter(['conversation' => $sender->username, 'token' => $messageId]));
    }

    /** What happened, without the sender's name: the row shows the name on its own line. */
    private function text(Notification $notification): string
    {
        $onComment = (bool) $notification->post_comment_id;

        return match ($notification->type) {
            Notification::NEW_TIP => $notification->transaction
                ? $this->line('Sent you a tip of :amount', ['amount' => SettingsServiceProvider::getWebsiteFormattedAmount(
                    PaymentsServiceProvider::getTransactionAmountWithTaxesDeducted($notification->transaction)
                )])
                : $this->line('No transaction data'),
            Notification::NEW_REACTION => $this->line($onComment ? 'Liked your comment' : 'Liked your post'),
            Notification::NEW_COMMENT => $this->line($notification->reel_id ? 'Commented on your reel' : 'Commented on your post'),
            Notification::COMMENT_REPLY => $this->line('Replied to your comment'),
            Notification::NEW_SUBSCRIPTION => $this->line('Subscribed to your profile'),
            Notification::WITHDRAWAL_ACTION => $notification->withdrawal
                ? $this->line(SettingsServiceProvider::leftAlignedCurrencyPosition() ? 'Withdrawal processed' : 'Withdrawal processed rightAligned', [
                    'currencySymbol' => SettingsServiceProvider::getWebsiteCurrencySymbol(),
                    'amount' => SettingsServiceProvider::formatNumber($notification->withdrawal->amount),
                    'status' => lcfirst(__($notification->withdrawal->status)),
                ])
                : $this->line('Notification'),
            Notification::NEW_MESSAGE => $this->line('Sent you a message'),
            Notification::EXPIRING_STREAM => $this->line('Your live streaming is about to end in 30 minutes. You can start another one afterwards.'),
            Notification::PPV_UNLOCK => $this->line('Unlocked your :type', ['type' => (string) $notification->PPVUnlockType]),
            Notification::MENTION => match (true) {
                $onComment => $this->line('Mentioned you in a comment'),
                (bool) $notification->post_id => $this->line('Mentioned you in a post'),
                default => $this->line('You were mentioned'),
            },
            default => $this->line('Notification'),
        };
    }

    /** @param array<string, string> $replace */
    private function line(string $key, array $replace = []): string
    {
        return rtrim(__($key, $replace), '.');
    }

    /** The message or comment the notification is about, shortened. */
    private function excerpt(Notification $notification, int $viewerId): ?string
    {
        $text = match ($notification->type) {
            Notification::NEW_MESSAGE => $notification->userMessage ? $this->messageText($notification->userMessage, $viewerId) : null,
            Notification::NEW_COMMENT, Notification::COMMENT_REPLY => $notification->reel_id
                ? $notification->reelComment?->message
                : $notification->postComment?->message,
            Notification::MENTION => $notification->postComment?->message,
            default => null,
        };
        $text = trim(strip_tags((string) $text));

        return $text === '' ? null : Str::limit($text, 140);
    }

    /** A locked paid message keeps its text hidden here too when text previews are off. */
    private function messageText(UserMessage $message, int $viewerId): string
    {
        if ((float) $message->price > 0 && MessengerController::hidesLockedText()
            && !PostsHelperServiceProvider::userPaidForMessage($viewerId, $message->id)) {
            return __('Paid message');
        }

        return $message->message ?: ($message->gif ? __('GIF') : __('Attachment'));
    }
}
