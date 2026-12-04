<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;

class RecordActionMenu
{
    /**
     * @param array<Action> $actions
     * @param array<string> $navigation
     */
    public static function make(array $actions, array $navigation = []): ActionGroup
    {
        $links = [];
        $changes = [];
        $deletions = [];

        foreach ($actions as $action) {
            if ($action instanceof DeleteAction || str_starts_with($action->getName(), 'delete')) {
                $deletions[] = $action;
            } elseif ($action instanceof ViewAction || in_array($action->getName(), $navigation, true)) {
                $links[] = $action;
            } else {
                $changes[] = $action;
            }
        }

        return self::groups([$links, $changes, $deletions]);
    }

    /** @param array<array<Action|ActionGroup>> $groups */
    public static function groups(array $groups): ActionGroup
    {
        return ActionGroup::make(array_map(
            fn (array $actions): ActionGroup => ActionGroup::make($actions)->dropdown(false),
            array_values(array_filter($groups)),
        ))
            ->label(__('Actions'))
            ->tooltip(__('Actions'))
            ->icon('heroicon-o-ellipsis-horizontal')
            ->iconSize('lg')
            ->iconButton()
            ->dropdownPlacement('bottom-end');
    }
}
