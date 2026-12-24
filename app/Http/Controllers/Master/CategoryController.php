<?php

namespace App\Http\Controllers\Master;

use App\Enums\ItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\StoreCategoryRequest;
use App\Http\Requests\Master\UpdateCategoryRequest;
use App\Models\ItemCategory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ItemCategory::class);

        $search = trim((string) $request->input('search', ''));
        $itemType = (string) $request->input('item_type', '');
        $status = (string) $request->input('status', 'all');
        $perPage = min(max((int) $request->input('per_page', 15), 5), 100);

        $allowedSorts = ['code', 'name', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'name';
        $sortDir = strtolower((string) $request->input('sort_dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = ItemCategory::query()
            ->with('parent:id,code,name')
            ->withCount(['items', 'children']);

        if ($search !== '') {
            $pattern = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw('LOWER(code) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern]);
            });
        }

        if ($itemType !== '' && ItemType::tryFrom($itemType) !== null) {
            $query->where('item_type', $itemType);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $categories = $query
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id', 'asc')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (ItemCategory $c) => [
                'id' => $c->id,
                'parent_id' => $c->parent_id,
                'parent' => $c->parent ? [
                    'id' => $c->parent->id,
                    'code' => $c->parent->code,
                    'name' => $c->parent->name,
                ] : null,
                'code' => $c->code,
                'name' => $c->name,
                'item_type' => $c->item_type->value,
                'description' => $c->description,
                'is_active' => $c->is_active,
                'items_count' => (int) $c->items_count,
                'children_count' => (int) $c->children_count,
            ]);

        $parentOptions = ItemCategory::parentOptionsCached();

        return Inertia::render('Master/Categories/Index', [
            'categories' => $categories,
            'parentOptions' => $parentOptions,
            'filters' => [
                'search' => $search,
                'item_type' => $itemType,
                'status' => $status,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validated();
        $category = ItemCategory::query()->create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'item_type' => $validated['item_type'],
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        $this->auditLogger->log(
            event: 'category.created',
            auditable: $category,
            newValues: $category->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Kategori barang berhasil ditambahkan.');
    }

    public function update(UpdateCategoryRequest $request, ItemCategory $category): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $category->toArray();
        $validated = $request->validated();

        $category->fill([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'item_type' => $validated['item_type'],
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $category->is_active),
        ])->save();

        $this->auditLogger->log(
            event: 'category.updated',
            auditable: $category,
            oldValues: $oldValues,
            newValues: $category->fresh()->toArray(),
            actor: $actor,
        );

        return back()->with('success', 'Kategori barang berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, ItemCategory $category): RedirectResponse
    {
        Gate::authorize('update', $category);

        /** @var User $actor */
        $actor = $request->user();

        $oldStatus = $category->is_active;
        $category->forceFill(['is_active' => ! $oldStatus])->save();

        $this->auditLogger->log(
            event: 'category.status_changed',
            auditable: $category,
            oldValues: ['is_active' => $oldStatus],
            newValues: ['is_active' => $category->is_active],
            actor: $actor,
        );

        return back()->with(
            'success',
            $category->is_active ? 'Kategori diaktifkan kembali.' : 'Kategori berhasil dinonaktifkan.'
        );
    }

    public function destroy(Request $request, ItemCategory $category): RedirectResponse
    {
        Gate::authorize('delete', $category);

        if ($category->items()->exists() || $category->children()->exists()) {
            return back()->with(
                'error',
                'Kategori tidak dapat dihapus karena masih memiliki barang atau subkategori. Nonaktifkan kategori jika tidak lagi digunakan.'
            );
        }

        /** @var User $actor */
        $actor = $request->user();

        $oldValues = $category->toArray();
        $category->delete();

        $this->auditLogger->log(
            event: 'category.deleted',
            auditable: $category,
            oldValues: $oldValues,
            actor: $actor,
        );

        return back()->with('success', 'Kategori berhasil dihapus.');
    }
}
