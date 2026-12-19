<?php

namespace App\Livewire;

use App\Http\Middleware\EnsureBotOwner;
use App\Models\BotUser;
use App\Models\ShopItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Imagick;
use Livewire\Component;
use Livewire\WithFileUploads;

class OwnerBackgrounds extends Component
{
    use WithFileUploads;

    public $upload;

    public string $newType = ShopItem::BACKGROUND;

    public string $newName = '';

    public int $newPrice = 500;

    public string $newSku = '';

    public string $newSeasonFrom = '';

    public string $newSeasonTo = '';

    public array $rows = [];

    public function mount(): void
    {
        $this->authorizeOwner();
        $this->loadRows();
    }

    private function loadRows(): void
    {
        $this->rows = ShopItem::query()->orderByRaw("CASE type WHEN 'background' THEN 0 WHEN 'frame' THEN 1 ELSE 2 END")->orderBy('sort')->orderBy('id')->get()
            ->mapWithKeys(fn (ShopItem $bg) => [$bg->id => [
                'name' => $bg->name,
                'price' => $bg->price,
                'sku_id' => (string) $bg->sku_id,
                'active' => $bg->active,
                'sort' => $bg->sort,
                'season_from' => self::seasonInput($bg->season_from),
                'season_to' => self::seasonInput($bg->season_to),
            ]])->all();
    }

    public function add(): void
    {
        $this->authorizeOwner();

        $this->validate([
            'newType' => ['required', Rule::in(ShopItem::TYPES)],
            'upload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:8192'],
            'newName' => ['required', 'string', 'max:64', Rule::unique('backgrounds', 'name')],
            'newPrice' => ['required', 'integer', 'min:0', 'max:100000000'],
            'newSku' => ['nullable', 'regex:/^\d{15,22}$/', Rule::unique('backgrounds', 'sku_id')],
            'newSeasonFrom' => ['nullable', 'date_format:Y-m-d', 'required_with:newSeasonTo'],
            'newSeasonTo' => ['nullable', 'date_format:Y-m-d', 'required_with:newSeasonFrom'],
        ], [
            'newSku.regex' => __('owner.sku_invalid'),
            'newSku.unique' => __('owner.sku_taken'),
            'newSeasonFrom.required_with' => __('owner.season_missing'),
            'newSeasonTo.required_with' => __('owner.season_missing'),
        ]);

        $file = Str::random(24).'.'.$this->upload->extension();
        Storage::disk('local')->putFileAs('backgrounds', $this->upload, $file);

        ShopItem::create([
            'name' => $this->newName,
            'type' => $this->newType,
            'file' => $file,
            'animated' => $this->isAnimated(ShopItem::pathFor($file)),
            'price' => $this->newPrice,
            'sku_id' => trim($this->newSku) ?: null,
            'active' => true,
            'season_from' => self::seasonDay($this->newSeasonFrom),
            'season_to' => self::seasonDay($this->newSeasonTo),
            'sort' => (int) ShopItem::query()->ofType($this->newType)->max('sort') + 1,
        ]);

        $this->reset(['upload', 'newName', 'newPrice', 'newSku', 'newSeasonFrom', 'newSeasonTo']);
        $this->loadRows();
        $this->dispatch('saved');
    }

    /**
     * Checks whether an image file has more than one frame. False if Imagick isn't installed.
     */
    private function isAnimated(?string $path): bool
    {
        if ($path === null || ! class_exists(Imagick::class)) {
            return false;
        }

        try {
            $image = new Imagick($path);
            $animated = $image->getNumberImages() > 1;
            $image->clear();

            return $animated;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Saves a row of the shop item table as soon as one of its fields changes.
     *
     * @param  mixed  $value
     * @param  string  $key  The changed field, e.g. 12.price.
     */
    public function updatedRows(mixed $value, string $key): void
    {
        $this->authorizeOwner();

        $id = (int) explode('.', $key)[0];
        if (! isset($this->rows[$id])) {
            return;
        }

        $this->resetValidation();
        $this->validate([
            "rows.$id.name" => ['required', 'string', 'max:64', Rule::unique('backgrounds', 'name')->ignore($id)],
            "rows.$id.price" => ['required', 'integer', 'min:0', 'max:100000000'],
            "rows.$id.sort" => ['required', 'integer'],
            "rows.$id.sku_id" => ['nullable', 'regex:/^\d{15,22}$/', Rule::unique('backgrounds', 'sku_id')->ignore($id)],
            "rows.$id.season_from" => ['nullable', 'date_format:Y-m-d'],
            "rows.$id.season_to" => ['nullable', 'date_format:Y-m-d'],
        ], ["rows.$id.sku_id.regex" => __('owner.sku_invalid'), "rows.$id.sku_id.unique" => __('owner.sku_taken')]);

        // Saved only once both ends are set (or both are empty), so the season can be typed one field at a time.
        $from = self::seasonDay($this->rows[$id]['season_from'] ?? null);
        $to = self::seasonDay($this->rows[$id]['season_to'] ?? null);
        $season = ($from === null) === ($to === null) ? ['season_from' => $from, 'season_to' => $to] : [];

        ShopItem::findOrFail($id)->update([
            'name' => trim($this->rows[$id]['name']),
            'price' => (int) $this->rows[$id]['price'],
            'sku_id' => trim((string) $this->rows[$id]['sku_id']) ?: null,
            'active' => (bool) $this->rows[$id]['active'],
            'sort' => (int) $this->rows[$id]['sort'],
            ...$season,
        ]);

        $this->dispatch('saved');
    }

    public function delete(int $id): void
    {
        $this->authorizeOwner();

        $item = ShopItem::findOrFail($id);
        $disk = Storage::disk('local');
        if ($disk->exists('backgrounds/'.$item->file)) {
            $disk->delete('backgrounds/'.$item->file);
        }
        BotUser::query()->where($item->column(), $id)->update([$item->column() => null]);
        $item->delete();

        $this->loadRows();
    }

    /**
     * Turns the value of a date field into a season day ("MM-DD"). The year doesn't matter.
     * Returns null for an empty or invalid date.
     */
    private static function seasonDay(?string $date): ?string
    {
        return $date && preg_match('/^\d{4}-(\d{2}-\d{2})$/', $date, $match) ? $match[1] : null;
    }

    /**
     * Turns a season day ("MM-DD") into a value for a date field, in a leap year so 02-29 works.
     */
    private static function seasonInput(?string $day): string
    {
        return $day ? "2000-{$day}" : '';
    }

    private function authorizeOwner(): void
    {
        abort_unless(EnsureBotOwner::check(Auth::id()), 403);
    }

    public function render()
    {
        return view('livewire.owner-backgrounds', [
            'items' => ShopItem::query()->get()->keyBy('id'),
            'owners' => DB::table('user_backgrounds')
                ->selectRaw('background_id, count(*) as total')->groupBy('background_id')->pluck('total', 'background_id'),
        ]);
    }
}
