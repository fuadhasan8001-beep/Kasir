<?php

namespace App\Livewire\Products;

use App\Models\Category;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class ManageProductCategories extends Component
{
    public string $name = '';

    public ?int $editingCategoryId = null;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function create(): void
    {
        $this->reset('name', 'editingCategoryId');
        $this->resetValidation();
    }

    public function edit(Category $category): void
    {
        $this->editingCategoryId = $category->id;
        $this->name = $category->name;
        $this->resetValidation();
    }

    public function save(): void
    {
        $category = $this->editingCategoryId === null
            ? null
            : Category::query()->findOrFail($this->editingCategoryId);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('categories', 'name')->ignore($category?->id)],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah digunakan.',
        ]);

        $name = trim($validated['name']);
        $slug = Str::slug($name) ?: Str::lower(Str::random(8));

        if (Category::query()->where('slug', $slug)->when($category, fn ($query) => $query->where('id', '!=', $category->id))->exists()) {
            $slug .= '-'.Str::lower(Str::random(5));
        }

        if ($category === null) {
            $category = new Category;
        }

        $category->fill(['name' => $name, 'slug' => $slug, 'is_active' => true])->save();
        $this->create();
        session()->flash('category-status', 'Kategori berhasil disimpan.');
        $this->dispatch('product-categories-updated');
    }

    public function cancelEdit(): void
    {
        $this->create();
    }

    public function render(): View
    {
        return view('livewire.products.manage-product-categories', [
            'categories' => Category::query()->withCount('products')->orderBy('name')->get(),
        ]);
    }
}
