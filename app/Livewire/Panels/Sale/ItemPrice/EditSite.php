<?php

namespace App\Livewire\Panels\Sale\ItemPrice;

use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\INV\ItemSiteExclusion;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class EditSite extends Component
{
    public $itemId;

    public $iran_code;

    public $item_title;

    public bool $exclude_from_site = false;

    #[On('panels.sale.item-price.edit-site.assign-data')]
    public function assignData($id)
    {
        $this->authorize('sales_item_site_edit');

        $item = Item::find($id);
        if ($item) {
            $this->itemId = $item->ItemID;
            $this->iran_code = $item->IranCode;
            $this->item_title = $item->Title;
            $this->exclude_from_site = ItemSiteExclusion::isExcluded((int) $item->ItemID);
            $this->resetValidation();

            $this->dispatch('modal-show', name: 'panels.sale.item-price.edit-site.modal');
        }
    }

    public function edit()
    {
        $this->authorize('sales_item_site_edit');

        $this->validate([
            'exclude_from_site' => ['boolean'],
            'iran_code' => $this->exclude_from_site ? ['nullable'] : ['required'],
        ]);

        $item = Item::find($this->itemId);
        if ($item) {
            $iranCode = trim((string) ($this->iran_code ?? ''));

            if (! $this->exclude_from_site || $iranCode !== '') {
                $item->IranCode = $iranCode === '' ? null : $iranCode;
                $item->save();
            }

            if ($this->exclude_from_site) {
                ItemSiteExclusion::exclude((int) $item->ItemID, Auth::id());
                Flux::toast(text: __('app.item_site_exclusion_saved'), variant: 'success');
            } else {
                if (ItemSiteExclusion::isExcluded((int) $item->ItemID)) {
                    ItemSiteExclusion::restoreItem((int) $item->ItemID);
                }

                Flux::toast(text: __('app.updated_successfully'), variant: 'success');
            }

            $this->dispatch('modal-close', name: 'panels.sale.item-price.edit-site.modal');
            $this->dispatch('panels.sale.item-price.items.refresh');
        }
    }

    public function render()
    {
        return view('livewire.panels.sale.item-price.edit-site');
    }
}
