<?php

namespace App\Livewire\Categories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

class CategoryManager extends Component
{
    public bool $embedded = false;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $type = 'expense';

    public string $icon = '';

    public string $color = '';

    public ?int $confirmDeleteId = null;

    public string $statusMessage = '';

    public function create(): void
    {
        $this->resetEditor();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $category = auth()->user()->categories()->findOrFail($id);
        Gate::authorize('update', $category);

        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->type = $category->type;
        $this->icon = $category->icon ?? '';
        $this->color = $category->color ?? '';
        $this->showForm = true;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $existingCategory = $this->editingId === null
            ? null
            : auth()->user()->categories()->findOrFail($this->editingId);

        if ($existingCategory !== null) {
            Gate::authorize('update', $existingCategory);
        }

        $categoryType = $existingCategory?->type ?? $this->type;
        $uniqueNameRule = Rule::unique('categories', 'name')
            ->where(fn (QueryBuilder $query) => $query->where('user_id', auth()->id())->where('type', $categoryType));

        if ($existingCategory !== null) {
            $uniqueNameRule->ignore($existingCategory->id);
        }

        $validated = $this->validate([
            'name' => [
                'required',
                'string',
                'max:80',
                $uniqueNameRule,
            ],
            'type' => [$existingCategory === null ? 'required' : 'exclude', Rule::in(['income', 'expense'])],
            'icon' => ['nullable', 'string', 'max:40'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.max' => 'Nama kategori maksimal 80 karakter.',
            'name.unique' => 'Nama kategori ini sudah digunakan untuk jenis yang sama.',
            'type.in' => 'Jenis kategori tidak valid.',
            'color.regex' => 'Warna harus menggunakan format hex, misalnya #10B981.',
        ]);

        $attributes = [
            'name' => $validated['name'],
            'type' => $categoryType,
            'icon' => $validated['icon'] ?: null,
            'color' => $validated['color'] ?: null,
        ];

        if ($existingCategory !== null) {
            $existingCategory->update($attributes);
            $this->statusMessage = 'Kategori berhasil diperbarui.';
        } else {
            auth()->user()->categories()->create($attributes + ['is_active' => true]);
            $this->statusMessage = 'Kategori berhasil ditambahkan.';
        }

        $this->showForm = false;
        $this->resetEditor();
    }

    public function toggleActive(int $id): void
    {
        $category = auth()->user()->categories()->findOrFail($id);
        Gate::authorize('update', $category);
        $category->update(['is_active' => ! $category->is_active]);
        $this->statusMessage = $category->is_active ? 'Kategori diaktifkan.' : 'Kategori dinonaktifkan.';
    }

    public function requestDelete(int $id): void
    {
        $category = auth()->user()->categories()->findOrFail($id);
        Gate::authorize('delete', $category);
        $this->confirmDeleteId = $category->id;
    }

    public function delete(): void
    {
        abort_if($this->confirmDeleteId === null, 404);

        $category = auth()->user()->categories()->findOrFail($this->confirmDeleteId);
        Gate::authorize('delete', $category);

        if ($category->transactions()->exists()) {
            $category->update(['is_active' => false]);
            $this->statusMessage = 'Kategori memiliki transaksi terkait, jadi kategori dinonaktifkan agar riwayat tetap utuh.';
        } else {
            $category->delete();
            $this->statusMessage = 'Kategori berhasil dihapus.';
        }

        $this->confirmDeleteId = null;
    }

    public function render(): mixed
    {
        $categories = auth()->user()->categories()
            ->withCount('transactions')
            ->when($this->search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        return view('livewire.categories.category-manager', [
            'incomeCategories' => $categories->where('type', 'income'),
            'expenseCategories' => $categories->where('type', 'expense'),
            'confirmedCategory' => $this->confirmDeleteId === null
                ? null
                : auth()->user()->categories()->withCount('transactions')->findOrFail($this->confirmDeleteId),
        ]);
    }

    private function resetEditor(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->type = 'expense';
        $this->icon = '';
        $this->color = '';
        $this->resetValidation();
    }
}
