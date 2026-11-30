<?php

namespace App\Http\Requests;

use App\Services\Media\ImageRules;
use App\Services\Settings\BusinessType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMenuItemRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            // GHS scale here — the controller converts to pesewas before
            // saving, same boundary pattern as PromotionManagementController.
            'base_price' => ['required', 'numeric', 'min:0.01'],
            'online_price' => ['nullable', 'numeric', 'min:0.01'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            // Products (pharmacies and shops, R2); uniqueness is ProductCatalogService's.
            'sku' => ['nullable', 'string', 'max:64'],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z-]+$/'],
            'unit_name' => ['nullable', 'string', 'max:30'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            // Weighed items (R8).
            'sold_by_weight' => ['nullable', 'boolean'],
            'scale_code' => ['nullable', 'digits_between:1,5'],
            // Serial numbers and warranty (R9).
            'tracks_serials' => ['nullable', 'boolean'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            // Medicines (pharmacies, R5).
            'generic_name' => ['nullable', 'string', 'max:255'],
            'strength' => ['nullable', 'string', 'max:60'],
            'dosage_form' => ['nullable', 'string', 'max:40'],
            'fda_number' => ['nullable', 'string', 'max:60'],
            'medicine_class' => ['nullable', 'in:otc,pharmacy,pom,controlled'],
            // Where a new pharmacy or shop product is sold (2026-11-30); missing = every branch.
            'branch_ids' => [Rule::requiredIf(! app(BusinessType::class)->isRestaurant() && $this->has('branch_ids_shown')), 'array', 'min:1'],
            'branch_ids.*' => ['integer', 'exists:branches,id'],
            // Expiry dates (pharmacies and shops, 2026-11-30).
            'has_expiry' => ['nullable', 'boolean'],
            // A new pharmacy or shop product's low-stock level, for every branch (owner, 2026-11-30).
            'low_stock_threshold' => [Rule::requiredIf(! app(BusinessType::class)->isRestaurant()), 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'option_group_ids' => ['nullable', 'array'],
            'option_group_ids.*' => ['integer', 'exists:option_groups,id'],
            'image' => app(ImageRules::class)->rules('menu_item'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...app(ImageRules::class)->messages('image', 'menu_item'),
            'branch_ids.required' => __('Tick at least one branch that sells it.'),
            'branch_ids.min' => __('Tick at least one branch that sells it.'),
            'low_stock_threshold.required' => __('Enter the low-stock level, e.g. 10, so you\'re warned before it runs out. Enter 0 to never warn.'),
        ];
    }
}
