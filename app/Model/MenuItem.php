<?php

namespace App\Model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved entry of a user navigation menu (Admin > Site > Menus).
 *
 * A menu with no rows renders its built-in default layout.
 *
 * @property int $id
 * @property string $menu
 * @property string $type
 * @property string|null $item_key
 * @property array<string, string>|null $label
 * @property string|null $icon
 * @property int|null $public_page_id
 * @property string|null $url
 * @property bool $open_in_new_tab
 * @property int $position
 * @property bool $enabled
 */
class MenuItem extends Model
{
    public const TYPE_BUILTIN = 'builtin';
    public const TYPE_LINK = 'link';
    public const TYPE_SEPARATOR = 'separator';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'menu', 'type', 'item_key', 'label', 'icon', 'public_page_id', 'url', 'open_in_new_tab', 'position', 'enabled',
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'label' => 'array',
        'public_page_id' => 'integer',
        'open_in_new_tab' => 'boolean',
        'position' => 'integer',
        'enabled' => 'boolean',
    ];

    public function publicPage(): BelongsTo
    {
        return $this->belongsTo(PublicPage::class);
    }
}
