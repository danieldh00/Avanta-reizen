<?php

namespace App\Domains\Cms;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * /api/menus: both site menus as a tree, and create, change and delete an item. Only the main menu has a submenu,
 * one level deep; an address is a path on this site (starts with /) or an https address.
 */
class MenuController
{
    public function __construct(private readonly CmsWrites $writes) {}

    public function index(): JsonResponse
    {
        $items = MenuItem::query()->orderBy('sort_order')->orderBy('label')
            ->get(['id', 'menu', 'parent_id', 'label', 'href', 'sort_order']);
        $menus = [];
        foreach (MenuName::cases() as $menu) {
            $top = $items->filter(fn (MenuItem $item): bool => $item->menu === $menu && $item->parent_id === null);
            $menus[] = [
                'key' => $menu->value,
                'label' => $menu->label(),
                'items' => $top->map(fn (MenuItem $item): array => self::present($item) + [
                    'children' => $items->where('parent_id', $item->id)->map(self::present(...))->values()->all(),
                ])->values()->all(),
            ];
        }

        return response()->json(['menus' => $menus, 'max_items' => MenuItem::MAX_PER_MENU]);
    }

    public function store(MenuItemRequest $request): JsonResponse
    {
        $values = $request->values();
        $item = DB::transaction(function () use ($request, $values): MenuItem {
            $item = new MenuItem($values);
            $this->checkPlacement($item);
            $item->save();
            $this->writes->record('menu_item.created', $request, $item, ['menu' => $item->menu->value]);

            return $item;
        });

        return response()->json(self::present($item->refresh()), 201);
    }

    public function update(MenuItemRequest $request, MenuItem $item): JsonResponse
    {
        $values = $request->values();
        DB::transaction(function () use ($request, $item, $values): void {
            $item->fill($values);
            if (! $item->isDirty()) {
                return;
            }
            $this->checkPlacement($item);
            $item->save();
            $this->writes->record('menu_item.updated', $request, $item, ['fields' => implode(',', array_keys($values))]);
        });

        return response()->json(self::present($item->refresh()));
    }

    public function destroy(Request $request, MenuItem $item): Response
    {
        DB::transaction(function () use ($request, $item): void {
            $this->writes->lockList('menus');
            $children = MenuItem::query()->where('parent_id', $item->id)->count();
            if (MenuItem::query()->whereKey($item->id)->delete() === 1) {
                $this->writes->record('menu_item.deleted', $request, $item, ['label' => $item->label, 'children' => $children]);
            }
        });

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private static function present(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'menu' => $item->menu->value,
            'parent_id' => $item->parent_id,
            'label' => $item->label,
            'href' => $item->href,
            'sort_order' => $item->sort_order,
        ];
    }

    /**
     * Checks where the (new or changed) item ends up, under the menu lock: a parent is a top item of the main menu
     * and not the item itself, an item with children stays a top item of the main menu, and a menu holds at most
     * MAX_PER_MENU items.
     */
    private function checkPlacement(MenuItem $item): void
    {
        $this->writes->lockList('menus');
        $hasChildren = $item->exists && MenuItem::query()->where('parent_id', $item->id)->exists();
        if ($item->parent_id !== null) {
            $parent = MenuItem::query()->whereKey($item->parent_id)->first(['id', 'menu', 'parent_id']);
            if ($parent === null || $parent->parent_id !== null || $parent->menu !== MenuName::Main || $parent->id === $item->id) {
                throw ValidationException::withMessages(['parent_id' => 'Kies een bovenliggend item uit het hoofdmenu.']);
            }
            if ($item->menu !== MenuName::Main) {
                throw ValidationException::withMessages(['menu' => 'Een submenu kan alleen in het hoofdmenu.']);
            }
            if ($hasChildren) {
                throw ValidationException::withMessages(['parent_id' => 'Dit item heeft zelf een submenu en blijft bovenaan.']);
            }
        }
        if ($hasChildren && $item->menu !== MenuName::Main) {
            throw ValidationException::withMessages(['menu' => 'Dit item heeft een submenu en blijft in het hoofdmenu.']);
        }
        $count = MenuItem::query()->where('menu', $item->menu->value)
            ->when($item->exists, fn ($query) => $query->whereKeyNot($item->id))->count();
        $this->writes->guardCount($count, MenuItem::MAX_PER_MENU, 'label', 'Een menu heeft hoogstens '.MenuItem::MAX_PER_MENU.' items.');
    }
}
