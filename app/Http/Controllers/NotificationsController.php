<?php

namespace App\Http\Controllers;

use App\Model\Notification;
use App\Providers\NotificationServiceProvider;
use App\Services\NotificationPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationsController extends Controller
{
    private const PER_PAGE = 20;

    protected $notificationTypes = [
        Notification::MESSAGES_FILTER,
        Notification::LIKES_FILTER,
        Notification::SUBSCRIPTIONS_FILTER,
        Notification::TIPS_FILTER,
        // Notification::PPV_UNLOCK_FILTER, // Uncomment to display PPV filter
        // Notification::PROMOS_FILTER, // Temporarily disabled
    ];

    /**
     * Renders the main notifications center view.
     * @param Request $request
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function index(Request $request)
    {
        $activeType = $request->route('type');
        $listOnly = $request->get('list');

        $notifications = $this->getUserNotifications($activeType);
        $notificationsCountOverride = NotificationServiceProvider::getUnreadNotifications();
        $markedAsRead = $this->markAsRead($notifications->getCollection());

        $presenter = app(NotificationPresenter::class);
        $viewerId = (int) Auth::id();
        $renewalIds = $presenter->renewalIds($notifications->getCollection());
        $notifications->through(fn (Notification $notification): array => $presenter->present(
            $notification,
            $viewerId,
            in_array($notification->id, $renewalIds, true)
        ));

        // Opening a page marks its own rows as read; the link clears whatever is left on other pages.
        $hasUnreadElsewhere = $notificationsCountOverride->total > $markedAsRead;

        if ($listOnly != null && $listOnly) {
            return view('elements.notifications.notifications-wrapper', [
                'notifications' => $notifications,
            ]);
        } else {
            return view('pages.notifications', [
                'notificationTypes' => $this->notificationTypes,
                'activeType' => $activeType,
                'notifications' => $notifications,
                'notificationsCountOverride' => $notificationsCountOverride,
                'hasUnreadElsewhere' => $hasUnreadElsewhere,
            ]);
        }
    }

    /**
     * Marks every notification of the signed-in user as read.
     */
    public function markAllAsRead(): RedirectResponse
    {
        Notification::query()->where(['to_user_id' => Auth::id(), 'read' => false])->update(['read' => true]);

        return back();
    }

    /**
     * Gets notification type by the current active filter.
     *
     * @param $filter
     * @return array
     */
    private function getNotificationTypesByActiveFilter($filter)
    {
        $types = [];
        if ($filter != null) {
            switch ($filter) {
                case Notification::MESSAGES_FILTER:
                    $types[] = Notification::NEW_COMMENT;
                    $types[] = Notification::COMMENT_REPLY;
                    $types[] = Notification::NEW_MESSAGE;
                    break;
                case Notification::LIKES_FILTER:
                    $types[] = Notification::NEW_REACTION;
                    break;
                case Notification::SUBSCRIPTIONS_FILTER:
                    $types[] = Notification::NEW_SUBSCRIPTION;
                    break;
                case Notification::TIPS_FILTER:
                    $types[] = Notification::NEW_TIP;
                    $types[] = Notification::PPV_UNLOCK; // comment this if we include separate filter for PPV
                    break;
                case Notification::PROMOS_FILTER:
                    $types[] = Notification::PROMOS_FILTER;
                    break;
                case Notification::PPV_UNLOCK_FILTER:
                    $types[] = Notification::PPV_UNLOCK;
                    break;
            }
        }

        return $types;
    }

    /**
     * Gets user notifications within the selected filter.
     *
     * @param $activeType
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    private function getUserNotifications($activeType)
    {
        $notifications = $this->notificationsQuery($activeType)
            ->with([
                'fromUser', 'post.user', 'postComment.post.user', 'reelComment', 'userMessage', 'withdrawal',
                'stream', 'transaction.sender', 'transaction.post.user', 'transaction.stream',
            ])
            ->paginate(self::PER_PAGE);

        // Two messages saved in the same second are both the sender's latest; keep one row.
        return $notifications->setCollection($notifications->getCollection()->unique(
            fn (Notification $notification): string => $notification->type === Notification::NEW_MESSAGE && $notification->from_user_id
                ? 'messages-'.$notification->from_user_id
                : $notification->id
        )->values());
    }

    /**
     * The signed-in user's notifications, newest first. Messages show as one row per sender: the latest
     * one, with how many from that sender are still unread.
     *
     * @param $activeType
     * @return Builder<Notification>
     */
    private function notificationsQuery($activeType): Builder
    {
        $notificationTypes = $this->getNotificationTypesByActiveFilter($activeType);
        $read = Notification::query()->getQuery()->getGrammar()->wrap('read');
        $latestMessages = Notification::query()
            ->where(['to_user_id' => Auth::id(), 'type' => Notification::NEW_MESSAGE])
            ->groupBy('from_user_id')
            ->selectRaw("from_user_id as sender_id, MAX(created_at) as latest_at, SUM(CASE WHEN {$read} = 0 THEN 1 ELSE 0 END) as unread_messages");

        return Notification::query()
            ->select('notifications.*', 'latest_messages.unread_messages')
            ->leftJoinSub($latestMessages, 'latest_messages', fn (JoinClause $join) => $join
                ->on('latest_messages.sender_id', '=', 'notifications.from_user_id')
                ->where('notifications.type', Notification::NEW_MESSAGE))
            ->where('notifications.to_user_id', Auth::id())
            ->where(fn ($query) => $query
                ->whereNull('latest_messages.latest_at')
                ->orWhereColumn('notifications.created_at', 'latest_messages.latest_at'))
            ->when(count($notificationTypes) > 0, fn ($query) => $query->whereIn('notifications.type', $notificationTypes))
            ->orderBy('notifications.created_at', 'desc');
    }

    /**
     * Marks the listed rows as read, with the older messages a sender's row stands for.
     *
     * @param Collection<int, Notification> $notifications
     * @return int how many notifications were marked
     */
    private function markAsRead(Collection $notifications): int
    {
        $marked = 0;
        $unreadIds = $notifications->where('read', false)->pluck('id');
        if ($unreadIds->isNotEmpty()) {
            $marked += Notification::query()->whereIn('id', $unreadIds)->update(['read' => true]);
        }
        $senders = $notifications->where('type', Notification::NEW_MESSAGE)->where('unread_messages', '>', 0)->pluck('from_user_id');
        if ($senders->isNotEmpty()) {
            $marked += Notification::query()
                ->where(['to_user_id' => Auth::id(), 'type' => Notification::NEW_MESSAGE, 'read' => false])
                ->whereIn('from_user_id', $senders)
                ->update(['read' => true]);
        }

        return $marked;
    }
}
