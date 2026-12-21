<?php

namespace App\Catalog;

use App\Domain\Menu\ItemBadge;
use App\Domain\Order\DiscountLevel;
use App\Domain\Order\DiscountSchedule;
use App\Domain\Outlet\CustomerDisplayTheme;
use App\Domain\Payment\CatalogTenderOption;
use App\Domain\Payment\Tender;
use App\Domain\Reason\ReasonKind;
use App\Domain\Staff\Permission;
use App\Domain\Table\FloorBoard;
use App\Domain\Table\TableShape;
use App\Models\Area;
use App\Models\Category;
use App\Models\Discount;
use App\Models\Item;
use App\Models\ItemAvailability;
use App\Models\ItemModifierGroup;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Outlet;
use App\Models\OutletSettings;
use App\Models\Reason;
use App\Models\Table;
use App\Models\TenderOption;
use App\Models\TenderOptionOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A whole catalogue document (resources/contracts/catalog-import.schema.json) brought into the current Tenant: each
 * record upserted by its code (an option by its group's and its own, a reason by its kind and text, an area or a table
 * by its outlet's code and its name, an outlet's tender option switch by the outlet's code and the option's), never
 * deleting one. The document is checked as a whole first and refused whole,
 * every problem keyed by its JSON path; then written in one transaction that raises each outlet's catalogue revision
 * once. A record listed is set exactly as listed, an optional field left out taking its default, and its place in its
 * list is its sort order; a record of a section the document has but does not list is reported missing, left as it
 * is. Running the same document again changes nothing.
 */
final class CatalogImport
{
    /** The document's sections, in the order they are written. */
    public const SECTIONS = ['categories', 'modifier_groups', 'items', 'discounts', 'reasons', 'tender_options', 'outlets'];

    /** A code: capital letters, digits and hyphens. */
    public const CODE = 'regex:/^[A-Z0-9][A-Z0-9-]*$/D';

    /** @var array<string, array{created: list<string>, updated: list<string>, unchanged: list<string>, missing: list<string>}> */
    private array $result = [];

    public function __construct(private readonly CatalogRevision $revision) {}

    /**
     * Check the document and bring it in.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, array{created: list<string>, updated: list<string>, unchanged: list<string>, missing: list<string>}> by section: the keys of the records created, updated, left as they were, and those on record the document leaves out
     *
     * @throws ValidationException
     */
    public function import(array $document): array
    {
        $this->check($document);

        return DB::transaction(fn (): array => $this->revision->batch(fn (): array => $this->write($document)));
    }

    /**
     * Refuse the document, whole, if anything in it is wrong.
     *
     * @param  array<string, mixed>  $document
     *
     * @throws ValidationException
     */
    public function check(array $document): void
    {
        $unknown = array_diff(array_keys($document), ['$schema', ...self::SECTIONS]);

        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys(array_map('strval', $unknown), 'Not a section of a catalogue.'));
        }

        Validator::make($document, $this->rules())->validate();

        $errors = [
            ...$this->checkModifierGroups($document['modifier_groups'] ?? []),
            ...$this->checkItems($document),
            ...$this->checkDiscounts($document),
            ...$this->checkReasons($document['reasons'] ?? []),
            ...$this->checkTenderOptions($document['tender_options'] ?? []),
            ...$this->checkOutlets($document),
        ];

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * The document's shape, field by field.
     *
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $sort = ['sometimes', 'boolean'];
        $money = ['integer', 'min:0', 'max:10000000'];

        return [
            '$schema' => ['sometimes', 'string'],

            'categories' => ['sometimes', 'list', 'max:500'],
            'categories.*' => ['array:code,name,group,active'],
            'categories.*.code' => ['required', 'string', 'max:20', self::CODE, 'distinct'],
            'categories.*.name' => ['required', 'string', 'max:100'],
            'categories.*.group' => ['sometimes', 'nullable', 'string', 'max:50'],
            'categories.*.active' => $sort,

            'modifier_groups' => ['sometimes', 'list', 'max:1000'],
            'modifier_groups.*' => ['array:code,name,full_name,min,max,slot,takeaway_only,active,options'],
            'modifier_groups.*.code' => ['required', 'string', 'max:20', self::CODE, 'distinct'],
            'modifier_groups.*.name' => ['required', 'string', 'max:50'],
            'modifier_groups.*.full_name' => ['required', 'string', 'max:100'],
            'modifier_groups.*.min' => ['required', 'integer', 'min:0', 'max:'.ModifierGroup::MAX_CHOICES],
            'modifier_groups.*.max' => ['required', 'integer', 'min:1', 'max:'.ModifierGroup::MAX_CHOICES],
            'modifier_groups.*.slot' => ['required', 'integer', 'min:1', 'max:'.ModifierGroup::SLOTS],
            'modifier_groups.*.takeaway_only' => ['sometimes', 'boolean'],
            'modifier_groups.*.active' => $sort,
            'modifier_groups.*.options' => ['required', 'list', 'max:100'],
            'modifier_groups.*.options.*' => ['array:code,name,price,is_default,takes_quantity,active'],
            'modifier_groups.*.options.*.code' => ['required', 'string', 'max:20', self::CODE],
            'modifier_groups.*.options.*.name' => ['required', 'string', 'max:100'],
            'modifier_groups.*.options.*.price' => ['required', ...$money],
            'modifier_groups.*.options.*.is_default' => ['sometimes', 'boolean'],
            'modifier_groups.*.options.*.takes_quantity' => ['sometimes', 'boolean'],
            'modifier_groups.*.options.*.active' => $sort,

            'items' => ['sometimes', 'list', 'max:10000'],
            'items.*' => ['array:code,category,name,subcategory,description,price,size,station,daypart,badge,combo_contents,active,modifier_groups'],
            'items.*.code' => ['required', 'string', 'max:20', self::CODE, 'distinct'],
            'items.*.category' => ['required', 'string'],
            'items.*.name' => ['required', 'string', 'max:100'],
            'items.*.subcategory' => ['sometimes', 'nullable', 'string', 'max:50'],
            'items.*.description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'items.*.price' => ['required', ...$money],
            'items.*.size' => ['sometimes', 'nullable', 'string', 'max:30'],
            'items.*.station' => ['sometimes', 'nullable', 'string', 'max:50'],
            'items.*.daypart' => ['sometimes', 'nullable', 'array:name,starts,ends'],
            'items.*.daypart.name' => ['required_with:items.*.daypart', 'string', 'max:50'],
            'items.*.daypart.starts' => ['required_with:items.*.daypart', 'date_format:H:i'],
            'items.*.daypart.ends' => ['required_with:items.*.daypart', 'date_format:H:i', 'different:items.*.daypart.starts'],
            'items.*.badge' => ['sometimes', 'nullable', Rule::enum(ItemBadge::class)],
            'items.*.combo_contents' => ['sometimes', 'nullable', 'list', 'max:20'],
            'items.*.combo_contents.*' => ['string', 'max:100'],
            'items.*.active' => $sort,
            'items.*.modifier_groups' => ['sometimes', 'list', 'max:20'],
            'items.*.modifier_groups.*' => ['array:group,required,defaults'],
            'items.*.modifier_groups.*.group' => ['required', 'string'],
            'items.*.modifier_groups.*.required' => ['sometimes', 'boolean'],
            'items.*.modifier_groups.*.defaults' => ['sometimes', 'nullable', 'list', 'max:'.ModifierGroup::MAX_CHOICES],
            'items.*.modifier_groups.*.defaults.*' => ['array:option,quantity'],
            'items.*.modifier_groups.*.defaults.*.option' => ['required', 'string'],
            'items.*.modifier_groups.*.defaults.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:'.ModifierGroup::MAX_CHOICES],

            'discounts' => ['sometimes', 'list', 'max:500'],
            'discounts.*' => ['array:code,name,description,level,percent_bp,amount,cap,category,requires_permission,days,active'],
            'discounts.*.code' => ['required', 'string', 'max:30', self::CODE, 'distinct'],
            'discounts.*.name' => ['required', 'string', 'max:100'],
            'discounts.*.description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'discounts.*.level' => ['required', Rule::enum(DiscountLevel::class)],
            'discounts.*.percent_bp' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'discounts.*.amount' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'discounts.*.cap' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'discounts.*.category' => ['sometimes', 'nullable', 'string'],
            'discounts.*.requires_permission' => ['sometimes', 'nullable', Rule::enum(Permission::class)],
            'discounts.*.days' => ['sometimes', 'nullable', 'list', 'min:1', 'max:7'],
            'discounts.*.days.*' => ['integer', 'between:1,7'],
            'discounts.*.active' => $sort,

            'reasons' => ['sometimes', 'array'],
            'reasons.*' => ['list', 'max:100'],
            'reasons.*.*' => ['string', 'max:100'],

            'tender_options' => ['sometimes', 'list', 'max:200'],
            'tender_options.*' => ['array:code,tender,name,active'],
            'tender_options.*.code' => ['required', 'string', 'max:'.CatalogTenderOption::MAX_CODE, 'regex:'.CatalogTenderOption::CODE, 'distinct'],
            'tender_options.*.tender' => ['required', Rule::in(array_map(fn (Tender $tender): string => $tender->value, Tender::withProviders()))],
            'tender_options.*.name' => ['required', 'string', 'max:'.CatalogTenderOption::MAX_NAME],
            'tender_options.*.active' => $sort,

            'outlets' => ['sometimes', 'list', 'max:1000'],
            'outlets.*' => ['array:outlet,settings,areas,availability,tender_options'],
            'outlets.*.outlet' => ['required', 'string', 'distinct'],
            'outlets.*.settings' => ['sometimes', 'array:service_charge_bp,service_charge_on_takeaway,tax_bp,tax_on_takeaway,cash_rounding,company_name,sst_registration_no,receipt_header,receipt_footer,customer_display_theme,order_number_prefix'],
            'outlets.*.settings.service_charge_bp' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'outlets.*.settings.service_charge_on_takeaway' => ['sometimes', 'boolean'],
            'outlets.*.settings.tax_bp' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'outlets.*.settings.tax_on_takeaway' => ['sometimes', 'boolean'],
            'outlets.*.settings.cash_rounding' => ['sometimes', 'boolean'],
            'outlets.*.settings.company_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'outlets.*.settings.sst_registration_no' => ['sometimes', 'nullable', 'string', 'max:30'],
            'outlets.*.settings.receipt_header' => ['sometimes', 'nullable', 'string', 'max:500'],
            'outlets.*.settings.receipt_footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'outlets.*.settings.customer_display_theme' => ['sometimes', Rule::enum(CustomerDisplayTheme::class)],
            'outlets.*.settings.order_number_prefix' => ['sometimes', 'string', 'regex:/^[A-Z]{1,4}$/D'],
            'outlets.*.areas' => ['sometimes', 'list', 'max:50'],
            'outlets.*.areas.*' => ['array:name,active,tables'],
            'outlets.*.areas.*.name' => ['required', 'string', 'max:50'],
            'outlets.*.areas.*.active' => $sort,
            'outlets.*.areas.*.tables' => ['sometimes', 'list', 'max:500'],
            'outlets.*.areas.*.tables.*' => ['array:name,seats,shape,x,y,rotation,active'],
            'outlets.*.areas.*.tables.*.name' => ['required', 'string', 'max:20'],
            'outlets.*.areas.*.tables.*.seats' => ['required', 'integer', 'min:1', 'max:'.Table::MAX_SEATS],
            'outlets.*.areas.*.tables.*.shape' => ['sometimes', Rule::enum(TableShape::class)],
            'outlets.*.areas.*.tables.*.x' => ['required', 'integer'],
            'outlets.*.areas.*.tables.*.y' => ['required', 'integer'],
            'outlets.*.areas.*.tables.*.rotation' => ['sometimes', 'integer'],
            'outlets.*.areas.*.tables.*.active' => $sort,
            'outlets.*.availability' => ['sometimes', 'list', 'max:10000'],
            'outlets.*.availability.*' => ['array:item,pos,kiosk,mini_program,mobile_app'],
            'outlets.*.availability.*.item' => ['required', 'string'],
            'outlets.*.availability.*.pos' => ['sometimes', 'boolean'],
            'outlets.*.availability.*.kiosk' => ['sometimes', 'boolean'],
            'outlets.*.availability.*.mini_program' => ['sometimes', 'boolean'],
            'outlets.*.availability.*.mobile_app' => ['sometimes', 'boolean'],
            'outlets.*.tender_options' => ['sometimes', 'list', 'max:200'],
            'outlets.*.tender_options.*' => ['array:option,offered'],
            'outlets.*.tender_options.*.option' => ['required', 'string'],
            'outlets.*.tender_options.*.offered' => ['required', 'boolean'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     * @return array<string, string>
     */
    private function checkModifierGroups(array $groups): array
    {
        $errors = [];

        foreach ($groups as $i => $group) {
            if ($group['max'] < $group['min']) {
                $errors["modifier_groups.{$i}.max"] = 'The max must be at least the min.';
            }

            $seen = [];

            foreach ($group['options'] as $j => $option) {
                if (isset($seen[$option['code']])) {
                    $errors["modifier_groups.{$i}.options.{$j}.code"] = "The option {$option['code']} is listed twice in the group.";
                }

                $seen[$option['code']] = true;
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, string>
     */
    private function checkItems(array $document): array
    {
        $categories = $this->categoryCodes($document);
        $groups = $this->groupsAfter($document);
        $errors = [];

        foreach ($document['items'] ?? [] as $i => $item) {
            if (! isset($categories[$item['category']])) {
                $errors["items.{$i}.category"] = "There is no category {$item['category']}.";
            }

            $seen = [];

            foreach ($item['modifier_groups'] ?? [] as $j => $link) {
                $path = "items.{$i}.modifier_groups.{$j}";
                $group = $groups[$link['group']] ?? null;

                if ($group === null) {
                    $errors["{$path}.group"] = "There is no modifier group {$link['group']}.";

                    continue;
                }

                if (isset($seen[$link['group']])) {
                    $errors["{$path}.group"] = "The modifier group {$link['group']} is listed twice for the item.";
                }

                $seen[$link['group']] = true;

                if ($group === false || ! isset($link['defaults'])) {
                    continue; // A group whose own limits are wrong is reported once, at the group.
                }

                $defaults = array_map(fn (array $default): array => ['option_id' => $default['option'], 'quantity' => $default['quantity'] ?? 1], $link['defaults']);

                foreach (DefaultOptions::problems($group->domain((bool) ($link['required'] ?? false)), $defaults) as $problem) {
                    $errors["{$path}.defaults"] = $problem;
                }
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, string>
     */
    private function checkDiscounts(array $document): array
    {
        $categories = $this->categoryCodes($document);
        $errors = [];

        foreach ($document['discounts'] ?? [] as $i => $discount) {
            $percent = $discount['percent_bp'] ?? null;
            $category = $discount['category'] ?? null;

            if (($percent === null) === (($discount['amount'] ?? null) === null)) {
                $errors["discounts.{$i}.percent_bp"] = 'Give a percentage or an amount, not both.';
            }

            if (($discount['cap'] ?? null) !== null && $percent === null) {
                $errors["discounts.{$i}.cap"] = 'Only a percentage takes a cap.';
            }

            if ($discount['level'] === DiscountLevel::Item->value && $category === null) {
                $errors["discounts.{$i}.category"] = 'An item discount needs its category.';
            } elseif ($discount['level'] === DiscountLevel::Bill->value && $category !== null) {
                $errors["discounts.{$i}.category"] = 'A bill discount takes no category.';
            } elseif ($category !== null && ! isset($categories[$category])) {
                $errors["discounts.{$i}.category"] = "There is no category {$category}.";
            }

            if (count(array_unique($discount['days'] ?? [])) !== count($discount['days'] ?? [])) {
                $errors["discounts.{$i}.days"] = 'A day is listed twice.';
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, list<string>>  $reasons
     * @return array<string, string>
     */
    private function checkReasons(array $reasons): array
    {
        $errors = [];

        foreach ($reasons as $kind => $texts) {
            if (ReasonKind::tryFrom((string) $kind) === null) {
                $errors["reasons.{$kind}"] = 'Not a kind of reason: '.implode(', ', array_column(ReasonKind::cases(), 'value')).'.';

                continue;
            }

            foreach (array_diff_assoc($texts, array_unique($texts)) as $j => $text) {
                $errors["reasons.{$kind}.{$j}"] = "The reason \"{$text}\" is listed twice.";
            }
        }

        return $errors;
    }

    /**
     * A tender option's code and tender are fixed once made (payments store the code): the document may not list an
     * option the Tenant has under another tender.
     *
     * @param  list<array<string, mixed>>  $options
     * @return array<string, string>
     */
    private function checkTenderOptions(array $options): array
    {
        $stored = TenderOption::query()->get()->keyBy('code');
        $errors = [];

        foreach ($options as $i => $option) {
            $tender = $stored[$option['code']]?->tender->value ?? $option['tender'];

            if ($tender !== $option['tender']) {
                $errors["tender_options.{$i}.tender"] = "{$option['code']} is ".($tender === Tender::Card->value ? 'a card' : 'an ewallet').' option: its tender is fixed.';
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, string>
     */
    private function checkOutlets(array $document): array
    {
        $outlets = Outlet::query()->pluck('id', 'code');
        $items = array_flip([...array_column($document['items'] ?? [], 'code'), ...Item::query()->pluck('code')->all()]);
        $tenderOptions = array_flip([...array_column($document['tender_options'] ?? [], 'code'), ...TenderOption::query()->pluck('code')->all()]);
        $errors = [];

        foreach ($document['outlets'] ?? [] as $i => $entry) {
            if (! $outlets->has($entry['outlet'])) {
                $errors["outlets.{$i}.outlet"] = "There is no outlet {$entry['outlet']}.";
            }

            [$areas, $tables] = [[], []];

            foreach ($entry['areas'] ?? [] as $j => $area) {
                if (isset($areas[$area['name']])) {
                    $errors["outlets.{$i}.areas.{$j}.name"] = "The area {$area['name']} is listed twice for the outlet.";
                }

                $areas[$area['name']] = true;

                foreach ($area['tables'] ?? [] as $k => $table) {
                    $path = "outlets.{$i}.areas.{$j}.tables.{$k}";

                    if (isset($tables[$table['name']])) {
                        $errors["{$path}.name"] = "The table {$table['name']} is listed twice for the outlet.";
                    }

                    $tables[$table['name']] = true;
                    $shape = isset($table['shape']) ? TableShape::from($table['shape']) : TableShape::forSeats($table['seats']);

                    foreach (FloorBoard::problems($shape, $table['x'], $table['y'], $table['rotation'] ?? 0) as $field => $problem) {
                        $errors["{$path}.{$field}"] = $problem;
                    }
                }
            }

            $listed = [];

            foreach ($entry['availability'] ?? [] as $j => $availability) {
                if (! isset($items[$availability['item']])) {
                    $errors["outlets.{$i}.availability.{$j}.item"] = "There is no item {$availability['item']}.";
                } elseif (isset($listed[$availability['item']])) {
                    $errors["outlets.{$i}.availability.{$j}.item"] = "The item {$availability['item']} is listed twice for the outlet.";
                }

                $listed[$availability['item']] = true;
            }

            $listed = [];

            foreach ($entry['tender_options'] ?? [] as $j => $switch) {
                if (! isset($tenderOptions[$switch['option']])) {
                    $errors["outlets.{$i}.tender_options.{$j}.option"] = "There is no tender option {$switch['option']}.";
                } elseif (isset($listed[$switch['option']])) {
                    $errors["outlets.{$i}.tender_options.{$j}.option"] = "The tender option {$switch['option']} is listed twice for the outlet.";
                }

                $listed[$switch['option']] = true;
            }
        }

        return $errors;
    }

    /**
     * The category codes there will be: the document's and the Tenant's.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, true>
     */
    private function categoryCodes(array $document): array
    {
        return array_fill_keys([...array_column($document['categories'] ?? [], 'code'), ...Category::query()->pluck('code')->all()], true);
    }

    /**
     * Each modifier group as it will be after the import, by code, with its options by code: the document's (with the
     * Tenant's options it leaves out) and the Tenant's other groups. False for a document group whose limits are wrong.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, ImportedGroup|false>
     */
    private function groupsAfter(array $document): array
    {
        $groups = [];
        $stored = ModifierGroup::query()->with('options')->get()->keyBy('code');

        foreach ($stored as $code => $group) {
            $groups[$code] = new ImportedGroup($group->min, $group->max, $group->options->mapWithKeys(fn (ModifierOption $option): array => [
                $option->code => ['price' => $option->price, 'takes_quantity' => $option->takes_quantity, 'active' => $option->active],
            ])->all());
        }

        foreach ($document['modifier_groups'] ?? [] as $group) {
            if ($group['max'] < $group['min']) {
                $groups[$group['code']] = false;

                continue;
            }

            $options = ($groups[$group['code']] ?? null) instanceof ImportedGroup ? $groups[$group['code']]->options : [];

            foreach ($group['options'] as $option) {
                $options[$option['code']] = ['price' => $option['price'], 'takes_quantity' => $option['takes_quantity'] ?? false, 'active' => $option['active'] ?? true];
            }

            $groups[$group['code']] = new ImportedGroup($group['min'], $group['max'], $options);
        }

        return $groups;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, array{created: list<string>, updated: list<string>, unchanged: list<string>, missing: list<string>}>
     */
    private function write(array $document): array
    {
        $this->result = [];

        if (isset($document['categories'])) {
            $this->writeCategories($document['categories']);
        }

        if (isset($document['modifier_groups'])) {
            $this->writeModifierGroups($document['modifier_groups']);
        }

        if (isset($document['items'])) {
            $this->writeItems($document['items']);
        }

        if (isset($document['discounts'])) {
            $this->writeDiscounts($document['discounts']);
        }

        if (isset($document['reasons'])) {
            $this->writeReasons($document['reasons']);
        }

        if (isset($document['tender_options'])) {
            $this->writeTenderOptions($document['tender_options']);
        }

        if (isset($document['outlets'])) {
            $this->writeOutlets($document['outlets']);
        }

        return $this->result;
    }

    /** @param  list<array<string, mixed>>  $categories */
    private function writeCategories(array $categories): void
    {
        $stored = Category::query()->get()->keyBy('code');
        $this->section('categories');

        foreach ($categories as $sort => $category) {
            $model = $stored[$category['code']] ?? new Category(['code' => $category['code']]);
            $model->fill([
                'name' => $category['name'],
                'group' => $category['group'] ?? null,
                'sort' => $sort,
                'active' => $category['active'] ?? true,
            ]);
            $this->save('categories', $category['code'], $model);
        }

        $this->missing('categories', $stored->keys()->diff(array_column($categories, 'code'))->all());
    }

    /** @param  list<array<string, mixed>>  $groups */
    private function writeModifierGroups(array $groups): void
    {
        $stored = ModifierGroup::query()->with('options')->get()->keyBy('code');
        $this->section('modifier_groups');
        $this->section('modifier_options');

        foreach ($groups as $group) {
            $model = $stored[$group['code']] ?? new ModifierGroup(['code' => $group['code']]);
            $model->fill([
                'name' => $group['name'],
                'full_name' => $group['full_name'],
                'min' => $group['min'],
                'max' => $group['max'],
                'slot' => $group['slot'],
                'takeaway_only' => $group['takeaway_only'] ?? false,
                'active' => $group['active'] ?? true,
            ]);
            $this->save('modifier_groups', $group['code'], $model);

            $options = $model->relationLoaded('options') ? $model->options->keyBy('code') : collect();

            foreach ($group['options'] as $sort => $option) {
                $optionModel = $options[$option['code']] ?? new ModifierOption(['code' => $option['code']]);
                $optionModel->modifier_group_id = $model->id;
                $optionModel->fill([
                    'name' => $option['name'],
                    'price' => $option['price'],
                    'is_default' => $option['is_default'] ?? false,
                    'takes_quantity' => $option['takes_quantity'] ?? false,
                    'sort' => $sort,
                    'active' => $option['active'] ?? true,
                ]);
                $this->save('modifier_options', "{$group['code']}/{$option['code']}", $optionModel);
            }

            $this->missing('modifier_options', $options->keys()
                ->diff(array_column($group['options'], 'code'))
                ->map(fn (string $code): string => "{$group['code']}/{$code}")
                ->all());
        }

        $this->missing('modifier_groups', $stored->keys()->diff(array_column($groups, 'code'))->all());
    }

    /** @param  list<array<string, mixed>>  $items */
    private function writeItems(array $items): void
    {
        $stored = Item::query()->with('modifierGroupLinks')->get()->keyBy('code');
        $categories = Category::query()->pluck('id', 'code');
        $groups = ModifierGroup::query()->with('options')->get()->keyBy('code');
        $this->section('items');

        foreach ($items as $sort => $item) {
            $model = $stored[$item['code']] ?? new Item(['code' => $item['code']]);
            $daypart = $item['daypart'] ?? null;
            $model->fill([
                'category_id' => $categories[$item['category']],
                'name' => $item['name'],
                'subcategory' => $item['subcategory'] ?? null,
                'description' => $item['description'] ?? null,
                'price' => $item['price'],
                'size' => $item['size'] ?? null,
                'station' => $item['station'] ?? null,
                'daypart_name' => $daypart['name'] ?? null,
                'daypart_starts' => $daypart['starts'] ?? null,
                'daypart_ends' => $daypart['ends'] ?? null,
                'badge' => $item['badge'] ?? null,
                'combo_contents' => $item['combo_contents'] ?? null,
                'sort' => $sort,
                'active' => $item['active'] ?? true,
            ]);

            $links = array_map(function (array $link) use ($groups): array {
                $group = $groups[$link['group']];
                $optionIds = $group->options->pluck('id', 'code');

                return [
                    'modifier_group_id' => $group->id,
                    'required' => (bool) ($link['required'] ?? false),
                    'default_options' => isset($link['defaults']) ? array_map(fn (array $default): array => [
                        'option_id' => $optionIds[$default['option']],
                        'quantity' => (int) ($default['quantity'] ?? 1),
                    ], $link['defaults']) : null,
                ];
            }, $item['modifier_groups'] ?? []);

            $linksChanged = ! $model->exists || $links !== $model->modifierGroupLinks->map(fn (ItemModifierGroup $link): array => [
                'modifier_group_id' => $link->modifier_group_id,
                'required' => $link->required,
                'default_options' => $link->default_options,
            ])->values()->all();

            $outcome = $this->save('items', $item['code'], $model, record: false);

            if ($linksChanged) {
                $model->linkModifierGroups($links);
                $outcome = $outcome === 'unchanged' ? 'updated' : $outcome;
            }

            $this->result['items'][$outcome][] = $item['code'];
        }

        $this->missing('items', $stored->keys()->diff(array_column($items, 'code'))->all());
    }

    /** @param  list<array<string, mixed>>  $discounts */
    private function writeDiscounts(array $discounts): void
    {
        $stored = Discount::query()->get()->keyBy('code');
        $categories = Category::query()->pluck('id', 'code');
        $this->section('discounts');

        foreach ($discounts as $sort => $discount) {
            $schedule = isset($discount['days']) ? new DiscountSchedule($discount['days']) : null;
            $model = $stored[$discount['code']] ?? new Discount(['code' => $discount['code']]);
            $model->fill([
                'name' => $discount['name'],
                'description' => $discount['description'] ?? null,
                'level' => $discount['level'],
                'percent_bp' => $discount['percent_bp'] ?? null,
                'amount' => $discount['amount'] ?? null,
                'cap' => $discount['cap'] ?? null,
                'category_id' => isset($discount['category']) ? $categories[$discount['category']] : null,
                'requires_permission' => $discount['requires_permission'] ?? null,
                'days' => $schedule === null || $schedule->isEveryDay() ? null : $schedule->days,
                'sort' => $sort,
                'active' => $discount['active'] ?? true,
            ]);
            $this->save('discounts', $discount['code'], $model);
        }

        $this->missing('discounts', $stored->keys()->diff(array_column($discounts, 'code'))->all());
    }

    /** @param  array<string, list<string>>  $reasons */
    private function writeReasons(array $reasons): void
    {
        $stored = Reason::query()->get()->keyBy(fn (Reason $reason): string => "{$reason->kind->value}/{$reason->text}");
        $this->section('reasons');
        $listed = [];

        foreach ($reasons as $kind => $texts) {
            foreach ($texts as $sort => $text) {
                $key = "{$kind}/{$text}";
                $listed[] = $key;
                $model = $stored[$key] ?? new Reason(['kind' => $kind, 'text' => $text]);
                $model->fill(['sort' => $sort, 'active' => true]);
                $this->save('reasons', $key, $model);
            }
        }

        $this->missing('reasons', $stored->filter(fn (Reason $reason): bool => isset($reasons[$reason->kind->value]))->keys()->diff($listed)->all());
    }

    /** @param  list<array<string, mixed>>  $options */
    private function writeTenderOptions(array $options): void
    {
        $stored = TenderOption::query()->get()->keyBy('code');
        $this->section('tender_options');

        foreach ($options as $sort => $option) {
            // The tender of one on record is fixed, and the check has made sure the document agrees.
            $model = $stored[$option['code']] ?? new TenderOption(['code' => $option['code'], 'tender' => $option['tender']]);
            $model->fill([
                'name' => $option['name'],
                'sort' => $sort,
                'active' => $option['active'] ?? true,
            ]);
            $this->save('tender_options', $option['code'], $model);
        }

        $this->missing('tender_options', $stored->keys()->diff(array_column($options, 'code'))->all());
    }

    /** @param  list<array<string, mixed>>  $outlets */
    private function writeOutlets(array $outlets): void
    {
        $items = Item::query()->pluck('id', 'code');
        $tenderOptions = TenderOption::query()->get()->keyBy('code');

        foreach ($outlets as $entry) {
            $outlet = Outlet::query()->where('code', $entry['outlet'])->firstOrFail();

            if (isset($entry['settings'])) {
                $this->section('settings');
                $settings = OutletSettings::of($outlet);
                $settings->fill([...(new OutletSettings)->getAttributes(), ...array_fill_keys(['company_name', 'sst_registration_no', 'receipt_header', 'receipt_footer'], null), ...$entry['settings']]);
                $this->save('settings', $outlet->code, $settings);
            }

            if (isset($entry['areas'])) {
                $this->writeFloor($outlet, $entry['areas']);
            }

            if (isset($entry['availability'])) {
                $this->writeAvailability($outlet, $entry['availability'], $items->all());
            }

            if (isset($entry['tender_options'])) {
                $this->writeOutletTenderOptions($outlet, $entry['tender_options'], $tenderOptions->all());
            }
        }
    }

    /**
     * An outlet's switches: an option listed is offered or not as listed; one switched off and not listed is
     * reported missing and stays off.
     *
     * @param  list<array{option: string, offered: bool}>  $switches
     * @param  array<string, TenderOption>  $options  by code
     */
    private function writeOutletTenderOptions(Outlet $outlet, array $switches, array $options): void
    {
        $stored = TenderOptionOutlet::query()->where('outlet_id', $outlet->id)->pluck('offered', 'tender_option_id')->all();
        $this->section('outlet_tender_options');
        $listed = [];

        foreach ($switches as $switch) {
            $option = $options[$switch['option']];
            $listed[$option->id] = true;
            $key = "{$outlet->code}/{$option->code}";
            $offered = (bool) $switch['offered'];

            if (($stored[$option->id] ?? true) === $offered) {
                $this->result['outlet_tender_options']['unchanged'][] = $key;

                continue;
            }

            TenderOptionOutlet::set($outlet, $option, $offered);
            $this->result['outlet_tender_options'][isset($stored[$option->id]) ? 'updated' : 'created'][] = $key;
        }

        $codes = collect($options)->mapWithKeys(fn (TenderOption $option): array => [$option->id => $option->code]);
        $this->missing('outlet_tender_options', collect($stored)
            ->filter(fn (bool $offered, string $optionId): bool => ! $offered && ! isset($listed[$optionId]))
            ->keys()
            ->map(fn (string $optionId): string => "{$outlet->code}/{$codes[$optionId]}")
            ->all());
    }

    /** @param  list<array<string, mixed>>  $areas */
    private function writeFloor(Outlet $outlet, array $areas): void
    {
        $storedAreas = $outlet->areas()->get()->keyBy('name');
        $storedTables = $outlet->tables()->get()->keyBy('name');
        $this->section('areas');
        $this->section('tables');
        $listedTables = [];

        foreach ($areas as $sort => $area) {
            $areaModel = $storedAreas[$area['name']] ?? $outlet->areas()->make(['name' => $area['name']]);
            $areaModel->fill(['sort' => $sort, 'active' => $area['active'] ?? true]);
            $this->save('areas', "{$outlet->code}/{$area['name']}", $areaModel);

            foreach ($area['tables'] ?? [] as $tableSort => $table) {
                $listedTables[] = $table['name'];
                $tableModel = $storedTables[$table['name']] ?? $outlet->tables()->make(['name' => $table['name']]);
                $tableModel->fill([
                    'area_id' => $areaModel->id,
                    'seats' => $table['seats'],
                    'shape' => $table['shape'] ?? TableShape::forSeats($table['seats'])->value,
                    'x' => $table['x'],
                    'y' => $table['y'],
                    'rotation' => $table['rotation'] ?? 0,
                    'sort' => $tableSort,
                    'active' => $table['active'] ?? true,
                ]);
                $this->save('tables', "{$outlet->code}/{$table['name']}", $tableModel);
            }
        }

        $this->missing('areas', $storedAreas->keys()->diff(array_column($areas, 'name'))->map(fn (string $name): string => "{$outlet->code}/{$name}")->all());
        $this->missing('tables', $storedTables->keys()->diff($listedTables)->map(fn (string $name): string => "{$outlet->code}/{$name}")->all());
    }

    /**
     * @param  list<array<string, mixed>>  $availability
     * @param  array<string, string>  $items  item IDs by code
     */
    private function writeAvailability(Outlet $outlet, array $availability, array $items): void
    {
        $stored = ItemAvailability::at($outlet);
        $this->section('availability');
        $listed = [];

        foreach ($availability as $entry) {
            $itemId = $items[$entry['item']];
            $listed[$itemId] = true;
            $now = $stored[$itemId] ?? ItemAvailability::everywhere();
            $wanted = array_merge(ItemAvailability::everywhere(), array_intersect_key($entry, $now));
            $changes = array_diff_assoc(array_map(boolval(...), $wanted), $now);
            $key = "{$outlet->code}/{$entry['item']}";

            if ($changes === []) {
                $this->result['availability']['unchanged'][] = $key;

                continue;
            }

            ItemAvailability::set($outlet, Item::query()->findOrFail($itemId), $changes);
            $this->result['availability'][isset($stored[$itemId]) ? 'updated' : 'created'][] = $key;
        }

        $codes = array_flip($items);
        $this->missing('availability', array_values(array_map(
            fn (string $itemId): string => "{$outlet->code}/{$codes[$itemId]}",
            array_keys(array_diff_key($stored, $listed)),
        )));
    }

    private function section(string $section): void
    {
        $this->result[$section] ??= ['created' => [], 'updated' => [], 'unchanged' => [], 'missing' => []];
    }

    /**
     * Save the record if it is new or changed, and record which.
     *
     * @return 'created'|'updated'|'unchanged'
     */
    private function save(string $section, string $key, Model $model, bool $record = true): string
    {
        $outcome = match (true) {
            ! $model->exists => 'created',
            $model->isDirty() => 'updated',
            default => 'unchanged',
        };

        if ($outcome !== 'unchanged') {
            $model->save();
        }

        if ($record) {
            $this->result[$section][$outcome][] = $key;
        }

        return $outcome;
    }

    /** @param  array<int, string>  $keys */
    private function missing(string $section, array $keys): void
    {
        $keys = array_values($keys);
        sort($keys, SORT_STRING);
        array_push($this->result[$section]['missing'], ...$keys);
    }
}
