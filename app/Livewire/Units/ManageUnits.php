<?php

namespace App\Livewire\Units;

use App\Models\Product;
use App\Models\Unit;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class ManageUnits extends Component
{
    use WithPagination;

    public string $search = '';

    public string $name = '';

    public ?int $editingUnitId = null;

    public function boot(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function edit(Unit $unit): void
    {
        $this->editingUnitId = $unit->id;
        $this->name = $unit->name;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('units', 'name')->ignore($this->editingUnitId)],
        ], [
            'name.required' => 'Nama satuan wajib diisi.',
        ]);

        $unit = $this->editingUnitId ? Unit::query()->findOrFail($this->editingUnitId) : new Unit;
        $abbreviation = $unit->exists ? $unit->abbreviation : $this->uniqueAbbreviation($validated['name']);

        $unit->fill([
            'name' => $validated['name'],
            'abbreviation' => $abbreviation,
            'decimal_places' => $unit->exists ? $unit->decimal_places : 0,
            'is_active' => true,
        ])->save();

        $this->resetForm();
        session()->flash('status', 'Satuan berhasil disimpan.');
    }

    public function delete(Unit $unit): void
    {

        if (Product::withTrashed()->where('unit_id', $unit->id)->exists() || $unit->productUnits()->exists() || $unit->priceOptions()->exists()) {
            session()->flash('status', 'Satuan tidak dapat dihapus karena masih terhubung dengan data barang.');

            return;
        }

        $unit->delete();
        session()->flash('status', 'Satuan berhasil dihapus.');
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset('name', 'editingUnitId');
        $this->resetValidation();
    }

    private function uniqueAbbreviation(string $name): string
    {
        $base = Str::slug($name) ?: 'unit';
        $abbreviation = Str::limit($base, 16, '');
        $suffix = 1;

        while (Unit::query()->where('abbreviation', $abbreviation)->exists()) {
            $ending = (string) $suffix++;
            $abbreviation = Str::limit($base, 16 - strlen($ending), '').$ending;
        }

        return $abbreviation;
    }

    public function render()
    {
        return view('livewire.units.manage-units', [
            'units' => Unit::query()
                ->when($this->search, fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
                ->orderBy('name')
                ->paginate(10),
        ]);
    }
}
