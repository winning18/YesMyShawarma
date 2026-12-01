---
paths:
  - "database/**"
  - "app/Models/**"
---

# Schema

Column lists are indicative. **Propose migrations before writing them.**

## Universal rules

- Money is `unsignedBigInteger` in pesewas. Never floats, never decimals.
- Datetimes stored UTC.
- Every branch-owned table carries `branch_id` and is covered by the branch global scope.
- Soft deletes on `menu_items`, `options`, `promotions`, `users`. Never on `orders`.

## Branches

```
branches
  id, name, slug, phone, address, ghanapost_code, lat, lng,
  opens_at, closes_at, is_accepting_orders, is_active,
  areas_served (json list of neighbourhood names, nullable — shown on the branch page and
  as schema.org areaServed; informational only, never limits delivery. Express POS 2b,
  replaced config/delivery_areas.php; YMS values copied from
  database/seeders/data/branch_areas.php by the 2026_11_15_110000 migration)

branch_working_hours
  id, branch_id, day_of_week (1=Mon..7=Sun), opens_at, closes_at
```

`is_accepting_orders` is a manual kill switch separate from opening hours — staff use it when
the kitchen is overwhelmed.

`branches.opens_at`/`closes_at` are a flat, same-every-day fallback — required at branch
creation, editable on the branch's own edit form, but otherwise inert. **They gate nothing and
customers never see them.** The real weekly schedule is `branch_working_hours`, one row per
`(branch_id, day_of_week)`, edited from its own "Working Hours" dashboard page
(`WorkingHoursService`) — this is what `isOpenAt()`/`isOpenNow()`/`nextOpening()` read for order
gating and what the customer-facing branch card's "Hours today" line reads for display
(`WorkingHoursService::todayLabel()`). A day with no row at all means "never configured"; a row
that exists with both `opens_at`/`closes_at` null means "deliberately closed that day" — two
different signals sharing the same null value, disambiguated only by row presence. A branch
with zero `branch_working_hours` rows fails open (`isOpenAt()` always true) so a branch that has
never touched the feature behaves exactly as before it existed.

## Menu

```
categories              id, name, slug, tagline, sort_order, is_active, is_beverage,
                        hero_image_path
                        (is_beverage = "these are drinks": never count toward
                        buy-X-get-Y, no WhatsApp reward, small side-by-side cards
                        on the menu, suggested on item pages. Replaced the
                        hard-coded "drinks" slug, Express POS 2b)
menu_items              id, category_id, name, slug, description,
                        base_price, image_path, is_active, sort_order
branch_menu_item        branch_id, menu_item_id, is_available, unavailable_until
option_groups           id, name, min_select, max_select, is_required
options                 id, option_group_id, name, price_delta, is_active
menu_item_option_group  menu_item_id, option_group_id, sort_order
menu_item_schedules     id, menu_item_id, branch_id, day_of_week, starts_at, ends_at
```

**Branch-level availability is mandatory.** Staff must mark an item sold out from a phone in
one tap. `unavailable_until` supports auto-restore at next opening.

`hero_image_path` is only ever set for the categories used in the home page hero slider — not
a general category photo field. `tagline` is the per-category slide caption shown alongside it,
a plain staff-editable string (not a hardcoded map).

A selected option's own quantity (`order_item_options.quantity`, default 1) only ever varies
for an option belonging to a multi-select group (`max_select > 1`) — a single-select group's
option (Size, Spice level) is always exactly one, same as before this column existed. It is a
fixed amount for the whole line, not multiplied by the order item's own `quantity`: "extra
cheese x2" means 2 total for that line, however many units are in it. `MenuPricingService`
enforces both rules — silently correcting any quantity submitted for a single-select option
back to 1, and folding a multi-select option's `price_delta × quantity` into the line total
once, never scaled by the item's quantity. `min_select`/`max_select`/`is_required` are
unaffected — they still count how many *distinct* options were chosen, regardless of any
option's own quantity.

`menu_item_schedules` is opt-in per item, per branch: a row means "on `day_of_week`
(0=Sunday..6=Saturday, matching Carbon), available between `starts_at` and `ends_at`" — plain
Africa/Accra local time, not a UTC instant, since this is a recurring weekly pattern tied to
the branch's own rhythm, not a point in time. An item with no rows is left entirely to the
manual `is_available` toggle. `ApplyMenuItemSchedules` (scheduled every 5 minutes) is the only
thing that writes `is_available` for items that do have rows — manual toggles on those still
work but get reasserted next run.

Price is always `menu_items.base_price` — no per-branch override.

### Products (pharmacies and shops, plan step R2, owner-approved 2026-11-27)

A pharmacy's or shop's product is a `menu_items` row, so the POS, website, cart, orders, branch
availability and reports work unchanged. Restaurants leave these empty.

```
menu_items      + sku varchar(64) nullable unique      -- product code; blank = made from the id (P-00042)
                + barcode varchar(64) nullable unique
                + unit_name varchar(30) nullable       -- "tablet", "piece": what base_price is for
                + cost_price unsignedBigInteger nullable  -- pesewas, never shown to customers
product_packs   id, menu_item_id (FK cascade), name varchar(60), units uint (base units in it),
                price, cost_price nullable (pesewas), barcode varchar(64) nullable unique,
                sort_order, timestamps; unique (menu_item_id, name)
```

- `App\Services\Menu\ProductCatalogService`: the fields (cedis in, pesewas out), the made-up SKU,
  packs, `findByCode()` (a scan: product barcode or SKU, else pack barcode) and the Products list
  search. **A barcode is unique across both tables**: the service checks, since the database can't.
- **Packs** save all at once, new ones included (`ProductCatalogService::savePacks()`; an empty
  new row is skipped; any mistake, nothing saved). `PackPriceCheck` warns, never blocks: a pack
  dearer than its units bought singly, priced below its cost, or more than
  `pack_discount_warning_percent` (setting, default 30, Settings) cheaper than singly.
- `ProductImportService`: CSV or Excel (openspout), from Products → Import or
  `expresspos:import-products`. Every row checked first; any error, nothing saved. SKU (then
  barcode) matches an existing product and updates it, so a file can be imported again; extra
  rows with the same SKU and only pack columns add packs.
- For pharmacies and shops only: the product fields, Pack sizes, Import (`retail` route
  middleware), the table-style Products list. Modifiers and combos are a restaurant's.
- Not yet: stock and cost snapshots (R4), medicine fields (R5).

### The pharmacy and shop till (plan step R3, owner-approved 2026-11-27)

```
order_items  + product_pack_id (nullable FK, null on delete) -- the pack sold
             + units uint default 1                         -- product units in one of this line (stock, R4)
             + list_price_snapshot nullable                 -- the price before a change at the till
             + price_changed_by (nullable FK users)         -- the manager who approved it
held_sales   id, branch_id, terminal_id nullable, user_id, label varchar(60) nullable, cart json, timestamps
refunds      + kind varchar(20) default 'refund'            -- 'return': items back at the till
             + shift_id (nullable FK)                       -- the till the money came from
refund_items id, refund_id (FK cascade), order_item_id (FK), quantity, amount (pesewas), timestamps
```

- `RetailPosService` (search and scan, sellable here only), `RetailPosController` (`retail`
  middleware). The cart line carries `pack_id`, `price`, `price_changed_by`; `MenuPricingService`
  prices a pack and a changed price; a pharmacy's or shop's line may hold up to 9,999
  (`CartService::maxLineQuantity()`; a restaurant's stays 20).
- **Approval:** `PinService::approver()` — the Staff ID + PIN of an owner, or a manager or general
  manager of the branch; 5 wrong tries lock it 15 minutes. At a pharmacy or shop those roles get a
  PIN on the Users page for this only; counter sign-in by PIN stays till staff only.
- **Held sales** (`HeldSaleService`): any cashier at the branch recalls one; cleared when its till
  closes (`ShiftService::end()`).
- **Returns** (`CounterReturnService`): found by receipt number, within `returns_days` (setting,
  default 7, 0 = none); each unit's money is its share of what was paid (discount and added tax
  shared out, never the delivery fee); given back the way the sale was paid, at once
  (`RefundService::directRefund()`: payments + order_events rows as every refund). A return
  counts against the till named in `shift_id`, not the till that made the sale
  (`OrderReportService::refundsInRange()`). An exchange is a return then a new sale; the till
  shows the difference.

### Stock for pharmacies and shops (plan step R4, owner-approved 2026-11-27)

```
stock_items        + menu_item_id (nullable FK, unique per branch)  -- a product's stock at a branch
stock_movements    + source_type, source_id (nullable)  -- order | purchase_order | stock_count | stock_transfer | refund
                   types + received, count (signed correction), transfer_out, transfer_in, returned
order_items        + cost_snapshot nullable   -- cost of one of this line when sold (pack cost, or unit cost × units)
refund_items       + restocked bool           -- went back on the shelf (false = damaged)
suppliers          id, name, phone, email, address, notes, timestamps        -- shared by every branch
purchase_orders    id, branch_id, supplier_id nullable, reference unique, status (draft|ordered|part_received|
                   received|cancelled), ordered_at, received_at, created_by, received_by, note, total, timestamps
purchase_order_items id, purchase_order_id, menu_item_id, product_pack_id nullable, quantity, units,
                   unit_cost (per product or per pack), quantity_received, timestamps
stock_counts       id, branch_id, status (open|finished|cancelled), started_by, finished_by, finished_at, note
stock_count_items  id, stock_count_id, stock_item_id, expected, counted nullable; unique per count
stock_transfers    id, from_branch_id, to_branch_id, status (sent|received|cancelled), sent_by, received_by,
                   sent_at, received_at, note, timestamps    -- no BranchScope: it belongs to both
stock_transfer_items id, stock_transfer_id, menu_item_id, units, received_units nullable
```

- One stock row per product per branch, in the product's own unit, made when first needed
  (`ProductStockService::itemFor()`). Every change goes through `StockService::record()` (signed
  change, movement with its source, low-stock alert as for ingredients) — never set quantity directly.
- **Sales** take `quantity × units` off when the order is accepted (a counter sale is, as it's paid);
  cancelled any time before handover (`accepted`, `preparing` or `ready`) the goods come back —
  unlike a restaurant, nothing was used up. Stock may go below zero: the till warns
  (`RetailPosService::stockWarning()`) and sells anyway (owner).
- **Receiving** (`PurchaseOrderService`): full or in parts; a delivery with no order is an order
  received at once. The latest cost becomes the product's (and pack's) cost price (owner).
- **Counts** (`StockCountService`): one open per branch; finishing applies `counted − expected` to
  each counted product, so sales during the count still count; blanks are left alone.
- **Transfers** (`StockTransferService`): out when sent, in when the receiving branch confirms what
  arrived (it may be less); cancelled before then, back to the sender.
- **Returns**: back on the shelf unless ticked Damaged (owner).
- **Across branches** (owner, 2026-11-30): Stock → **All branches** (`InventoryController::
  allBranches()`, `ProductStockService::byBranch()`): every product's stock per branch and the total;
  owners see every branch, general managers theirs, managers keep Stock levels. **Split a
  delivery** (Receive stock, owners and GMs with two or more branches): a quantity per branch,
  saved as one receipt per branch (`PurchaseOrderService::receiveSplit()`, all or nothing, a shared
  `SPLIT-…` reference in each note); batch and expiry shared, serials per branch. **Where a new
  product is sold**: Add product ticks branches (all ticked; unticked = switched off there), and
  the import's optional Branches column (names; blank = every branch when new, unchanged when not).
- **Reports** (`InventoryReportService`): profit by product (sales − returns − cost; restocked
  returns give their cost back), stock value at the latest cost, products in stock not sold for N
  days. Screens under Stock (`dashboard/inventory`, `retail` middleware), `stock.manage`.

### Prices per branch and online prices (owner-approved 2026-11-30, GAP 16)

```
branch_prices   id, branch_id, menu_item_id, product_pack_id nullable, price, online_price nullable
                (pesewas), timestamps; unique (branch, item, pack)   -- no row: the usual price
menu_items      + online_price nullable   -- the website price when every branch shares prices
product_packs   + online_price nullable
setting         prices_by_branch (off by default: one price everywhere, as before)
```

- `BranchPriceService` is the one place a selling price is worked out; `MenuPricingService::
  priceItem($branch, $item, $online)` asks it (orders: `$online` = channel web; the website cart
  online, the till's `PosCartService` not). Off: the product's/pack's own price, online its
  `online_price` if set. On: the branch's row wins (online: its online price, else its price);
  no row, the usual price. Any business type (restaurants opt in too); options stay global.
- **Shown where it's sold**: the `prices:online` (website, the customer's chosen branch) and
  `prices:till` (POS) middleware set `useFor()`; products and packs loaded in that request carry
  that price in `base_price` / `price` for display (AppServiceProvider `retrieved` listeners). The
  real price is kept and put back before any save, and pricing reads the real one.
- Set on the product's page, **Prices at each branch** (`BranchPriceController`): owners for
  every branch, general managers for theirs. Product form and packs get an optional online price
  (Website module).
- **Open sales**: the cart remembers each line's price as last shown (`seen_price`);
  `CartService::priceChanges()` names any that moved once ("Price of X changed to GH₵ 50.00"), on
  the till, and placing the sale stops once (422 `price_changed`) so the cashier sees the new total
  first. Held sales and a table's unsent items work the same; rounds already sent keep their
  price; paid sales and existing credit never change.
- Settings → Prices (owners and GMs, two or more branches): switch on; switching off asks which
  branch's prices become everyone's (`setEnabled(false, $branchId)` copies them to the
  product/pack prices and removes every row). Onboarding: `expresspos:new-client --branch-prices`
  (provision.sh's 23rd value `different`); the admin portal doesn't ask yet.

### Pharmacy (plan step R5, owner-approved 2026-11-27)

```
menu_items          + generic_name, strength, dosage_form, fda_number,
                      medicine_class (otc | pharmacy | pom | controlled; null = not a medicine)
stock_batches       id, stock_item_id (FK), batch_number nullable, expiry_date nullable, quantity,
                    received_quantity, purchase_order_item_id nullable, timestamps
order_item_batches  id, order_item_id (FK), stock_batch_id (FK), units, timestamps
prescriptions       id, branch_id, order_id nullable, patient_name, patient_phone, prescriber_name,
                    prescriber_facility, issued_on, prescription_number, photo_path (private disk),
                    approved_by (FK users), notes, timestamps
```

- Only for a pharmacy (`BusinessType::PHARMACY`; Blade `@pharmacy`), and batches only for a product
  with a medicine class (`BatchService::tracks()`; widened 2026-11-30, see below).
- **Batches** (`BatchService`): received with number and expiry (required; a past expiry refused);
  sold earliest expiry first (FEFO), recorded in `order_item_batches`; stock with no batch sold
  after; **expired stock never sold** (owner) — the till and placement refuse when it's all that's
  left; written off as an `expired` movement. Returns and cancellations go back into the batch
  they came from; a count's correction and a cancelled transfer refill earliest expiry first.
  Transfers: the receiving branch enters batch and expiry from the boxes (the schema doesn't
  carry them across).
- **At the till** (`PharmacySaleService`): Pharmacy medicine, Prescription-only and Controlled
  need a manager's Staff ID + PIN (owner: any manager, not a pharmacist role); Prescription-only
  and Controlled also the prescription (patient, prescriber, date required). The approval covers
  the restricted items present when given. Placed: a `pharmacy_check` order_events row and the
  prescription linked to the order. Held, the approval goes.
- **Online**: Prescription-only and Controlled never sold online (CartController and
  OrderCreationService refuse; the item page says "Prescription needed").
- **Controlled drugs register** (`ControlledRegisterService`): read from stock_movements, with the
  sale's prescription and approver, running balance; printable.
- **Expiry**: Stock → Expiry lists batches within `expiry_warning_days` (setting, default 90);
  `expresspos:expiry-alerts` texts the owner Mondays 08:00 Accra (and pushes, see Stock alerts below).

### Expiry beyond medicines and stock alerts (owner, 2026-11-30)

```
menu_items         + has_expiry bool default false   -- kept in batches with expiry dates; on for every medicine
stock_count_items  + expiry_date date nullable       -- the expiry of extra units a count found
```

- **Has expiry date** (product form, pharmacies and shops): `BatchService::tracks()` is now
  `has_expiry` or a medicine class, at any pharmacy or shop, so a shop's milk or a pharmacy's baby
  formula gets batches, FEFO, "expired never sold", Stock → Expiry (now shops too) and the alert.
  A medicine always has it (`ProductCatalogService` forces it; the migration set it on every
  medicine). Variants copy the parent's.
- **Counts**: extra units (counted > expected) of such a product need their expiry
  (`StockCountService::finish()` refuses without it); they become a batch of their own with that date.
- **A new product's low-stock level** is required on the product form at a pharmacy or shop and set
  at every branch (`ProductStockService::setLevelEverywhere()`); a stock row made later (a new
  branch, a variant) starts at the product's (or parent's) highest level elsewhere.
- **Import** (`ProductImportService`): optional "Low-stock level" (set at every branch) and "Has
  expiry date" (Yes/No) columns; blank or missing leaves a product as it is (a new one: 0, no
  expiry). A medicine always has an expiry date; a variant row left blank follows its parent.
- **The Expiry tag** (`components/expiry-tag`): beside every product that has expiry dates on the
  Products list, Stock levels, the till's search, stock counts, purchase orders, transfers and
  receiving. Receiving puts "Batch no." and "Expiry date *" (labelled) on their own row under the
  product, so the date box is always in view on a phone.
- **Who hears** (`StockAlertNotifier`): low stock (as it crosses the level) and the weekly expiry
  alert — an SMS to owners only (as before), and a browser push to owners and the branch's general
  managers and managers, opening the Dashboard; the branch's stock managers get it too, opening
  the stock page or Expiry (they have no Dashboard).
- **Dashboard → Stock alerts** (`StockAttentionService`, `dashboard/performance/partials/
  stock-alerts`): per branch the person sees there (owner all, GM theirs, manager their own),
  what's below its level (a restaurant's ingredients with the Stock module, a pharmacy's or shop's
  products) and expired / expiring batches; a "Get alerts on this device" button
  (`partials/push-register-script`, shared with the order alarm). Hidden for a restaurant without
  the Stock module.
- Prescription photos: private disk, `orders.refund` holders only, never cached.

**To confirm with the pilot pharmacist (assumed from common Ghana practice, 2026-11-27):**
1. The four classes and what each needs (an approval for Pharmacy medicine; a prescription for
   Prescription-only and Controlled); whether a pharmacist (not any manager) must approve.
2. Which prescription details are required, and how long prescriptions and the register are kept.
3. The controlled drugs register's format (columns, signatures, a bound book as well?).
4. Expiry: the warning period (90 days), near-expiry selling, write-off and disposal records.
5. Whether Pharmacy medicines may be sold online; FDA number on receipts.

### NHIS and insurance (plan step R6, owner-approved 2026-11-28)

```
payers        id, name, kind (nhis | private), copay_percent (0 for NHIS), notes, is_active, timestamps
payer_prices  id, payer_id, menu_item_id, product_pack_id nullable, code nullable, price; unique per
              payer/product/pack -- no row: not covered
claims        id, branch_id, order_id unique, payer_id, member_name, member_number, ccc_code nullable,
              status (to_submit|submitted|part_paid|paid|rejected), amount, paid_amount, submitted_at,
              paid_at, rejection_reason, created_by, notes, timestamps
claim_items   id, claim_id, order_item_id, code, quantity, unit_price, amount, timestamps
orders        + claim_total default 0   -- the scheme's share; the customer paid total − claim_total
```

- A pharmacy's only (`pharmacy` route middleware, `@pharmacy`). Any cashier bills a sale to a
  scheme at the till (owner) with the member's name, number and (NHIS) CCC — kept in the session
  with the cart (`PosPayerService`), cleared when placed or held.
- `PayerPricingService`: a line the scheme prices (for that pack, or the product) is charged at the
  scheme's price and the scheme owes it less the co-pay — **no co-pay on NHIS** (owner: the NHIS
  price only). Uncovered, free and price-changed lines the patient pays. No promotion with a scheme.
- `OrderCreationService` stores `claim_total`; the customer's payment row is `total − claim_total`;
  `ClaimService::createFor()` makes the claim and its lines.
- **Till takings exclude `claim_total`** (`OrderReportService::financialSummary()` `till_total`);
  revenue keeps the full value. A scheme sale can't be returned at the till (a manager's job).
- Claims (`ClaimService`, `orders.refund`: owner and managers): mark submitted, payments in parts,
  rejection with reason, a month's CSV export per scheme, what each scheme owes. Each step writes
  an order_events bookkeeping row on the sale. Scheme price lists import from CSV/Excel
  (`PayerPriceImportService`: SKU, then barcode, then exact name).

**To confirm with the pilot pharmacy (assumed from common Ghana practice, 2026-11-28):**
1. NHIS: no charge to the patient for covered medicines; what the CCC and member checks need.
2. NHIA's claim submission format (e-claims) — the export is CSV until it's known.
3. Which insurers they take, each one's co-pay and claim format, pre-authorisation.
4. Returns and refunds of a scheme sale: what goes back to the patient, how the claim changes.

### Variants (plan step R7, owner-approved 2026-11-28; the `variants` module)

```
menu_items  + parent_id (nullable FK menu_items, cascade)  -- a variant's parent (family)
            + variant_attributes json nullable            -- on the parent: {"Size":["S","M"],"Colour":["Black"]}
            + variant_values json nullable                -- on a variant: {"Size":"M","Colour":"Black"}
```

- Shops and pharmacies only (`BusinessType::RETAIL_ONLY_MODULES`); a restaurant has Modifiers.
- A variant is an ordinary product row ("Shirt — M / Black") with its own SKU, barcode, price and
  stock, so the till, stock, purchase orders, counts, transfers, returns and reports need nothing
  more. `VariantService::setOptions()` makes one per new combination (up to 3 options, 200
  variants); a dropped combination is switched off, never deleted.
- **The parent is never sold** (`MenuPricingService` refuses it: choose a size or colour). Lists
  show the parent (Products, the till's search with a button per variant and its stock, the
  website); stock pages list the variants, not the parent.
- Website: the parent's page has a picker (sold-out variants shown, not pickable); a variant's own
  address redirects to the parent; sitemaps and menus list parents only.
- Import: a "Variant of" column (the parent's SKU, earlier in the file or in Products) with Size,
  Colour or Style columns; name, category and price default to the parent's.
- **Bulk pricing** (owner, 2026-11-30): the sizes and colours table saves every row at once
  (`VariantService::updateVariants()`: price, cost, barcode, SKU, on sale; any mistake, nothing
  saved). **Change prices** above it fills the boxes in the browser (price or cost; every variant
  or one choice such as Size = XL; set to, add, or change by % rounded to the nearest 50
  pesewas) and nothing saves until Save all. Each variant has its own cost price. When the
  parent's price changes, only variants still at the old price follow
  (`followParentPrice()`); one priced on purpose keeps its price.

### Weighed items (plan step R8, owner-approved 2026-11-28; the `weighed_items` module)

```
menu_items   + sold_by_weight bool default false   -- base_price is then per kg; unit_name kg
             + scale_code varchar(10) nullable unique  -- the product's PLU on the label scale
order_items  + weight_grams nullable               -- the weight a weighed line sold
```

- Shops and pharmacies only. `MenuPricingService`: a weighed line needs a weight; its price is
  `base_price × grams / 1000` (cost likewise), named "Tomatoes 0.750 kg".
- **Scale labels** (`ScaleLabelService`): EAN-13 `2X PPPPP VVVVV C` — in-store prefix 20–29, the
  5-digit scale code, 5 digits of value, check digit. The value is the weight in grams, or the
  price in pesewas (setting `scale_label_mode`, weight unless set). Read at the till's scan.
- Stock is in kg (`ProductStockService::lineUnits()`); returns put the kilos back.
- Website: a weighed item is bought in fixed weights (`CartService::WEIGHT_STEPS`, 0.5–5 kg, owner);
  the order is charged at the chosen weight, never adjusted after packing. No quick Add on cards.

### Serial numbers and warranty (plan step R9, owner-approved 2026-11-28; the `serials` module)

```
menu_items      + tracks_serials bool default false, warranty_months nullable
serial_numbers  id, menu_item_id, branch_id, serial varchar(60) unique, status (in_stock | in_transit |
                sold | written_off), purchase_order_item_id nullable, order_item_id nullable (the sale
                line), sold_at, warranty_until (date), timestamps
```

- Shops and pharmacies only (`SerialService`). Received: one serial per unit, scanned (count must
  match). Units on the shelf from before: added once from the product's Serials page (owner);
  until then they can't be sold.
- **Sold only by scanning the serial** (owner: never without): the till's scan finds an in-stock
  serial here and adds that unit (`CartService::addSerial()`, one line per product, a unit per
  serial, never twice); `MenuPricingService` refuses a line whose serials don't match its quantity;
  `OrderCreationService` marks each sold with `warranty_until` (sale date + months). The receipt
  prints "S/N … · warranty to …".
- Returns: back in stock, or written off if damaged. Transfers: the receiving branch scans the
  units that arrived, which move to it (`in_transit` unused: a phone is only sold by scanning it).
- Warranty look-up (Warranty look-up page, anyone at the counter): a serial's sale, customer and
  warranty, any branch.

### Customer credit (plan step R10, owner-approved 2026-11-28; the `customer_credit` module, any business)

```
credit_accounts  id, customer_id unique, account_name nullable, credit_limit, balance (owed, signed),
                 is_active, notes, created_by, timestamps   -- shared by every branch
credit_entries   id, credit_account_id, branch_id, type (sale|payment|refund|adjustment), amount (signed:
                 + owes more), order_id nullable, method (cash|momo|bank|cheque) nullable, shift_id
                 nullable (the till that took a payment), reference, recorded_by, note, created_at
orders.payment_method  + 'account' (Order::ON_ACCOUNT): manually settled, payment_status paid
```

- `CreditService`: `balance` changes only through an entry (locked), like stock. The owner and
  managers open accounts (by normalised phone; one per customer) and set limits (`orders.refund`).
- **On account at the till**: the account holder is the order's customer; over the limit needs a
  manager's Staff ID + PIN (owner) — `PinService::approvesAtTheTill()` gives managers an approval
  PIN wherever this module is on, restaurants included. Checked in `OrderCreationService` against
  the final total (less any NHIS/insurance share).
- **Till cash** (`OrderReportService`): account sales are revenue but not till takings; payments
  taken at a till (cash/MoMo, `shift_id`) are added to it (`tillPayments()`); back-office payments
  (bank/cheque) touch no till. A refund of an account sale goes on the account
  (`RefundService::complete()` → `CreditService::refund()`), never out of a till.
- Statements (printable, or the balance by SMS with Customer SMS) and ageing (payments clear the
  oldest sales first: 0–30, 31–60, 61–90, over 90 days).

## Customers

```
customers           id, phone (unique, nullable), name, email, password,
                    phone_verified_at, marketing_opt_in, marketing_opted_out_at,
                    imported_at (nullable), suspended_at, suspended_by, suspension_reason
customer_addresses  id, customer_id, label, delivery_area_id (nullable), area_other (nullable),
                    ghanapost_code (nullable), landmark, lat, lng, is_default
```

`phone` is the identity key, normalised to E.164, for every path except one: a POS walk-in who
declines to give it. Web checkout and registration still require it. A guest row is created on
first order; registration sets `password` on the existing row so history carries over.
`CustomerService::findOrCreateByPhone()` never looks up or reuses a row by a null phone — each
phone-less walk-in gets its own fresh, un-findable-again `Customer` row, never merged with
another's order history. MySQL's unique index already permits multiple NULLs, so this needed no
index change alongside the nullable column.

**Imported leads** (Customers → Import contacts, `CustomerImportService`, `customers.broadcast`):
outside contacts from a CSV become ordinary `customers` rows with no orders — no separate leads
table (owner, 2026-10-21). If one orders later, `findOrCreateByPhone()` finds the same row, so
their history joins up. An import never changes an existing row except to fill a missing name.
Every number in an uploaded file gets `imported_at` (first upload only): that's the **Uploaded
contacts** list in SMS broadcasts. Uploads before 2026-11-20 weren't recorded; the migration
filled them in as customers with a phone, no account and no orders.

Free-text `landmark` is required on delivery orders; `ghanapost_code` is optional. Riders use both.

**My account** (owner, 2026-11-11, `Customer\Account\*` controllers): a logged-in customer edits
name/email/password, toggles SMS offers (`marketing_opted_out_at`, the same flag as the broadcast
opt-out link), sees their orders with Order again (`ReorderService` — current branch, unavailable
items skipped and named, free promo lines never copied), and manages `customer_addresses`
(`CustomerAddressService` — saved from checkout's "Save this address" tick, or added with the
phone's current location; first one is the default; picking one at checkout fills every delivery
field including lat/lng). Changing `phone` needs a 6-digit code texted to the new number
(`SmsCodeService`: cache-only, HMAC-stored, 10-minute expiry, 5 tries, 3 texts per number per 10
minutes); a number held by another registered or suspended customer is refused, and a guest row
on it is merged in — its orders move over with an `order_events` row each (`meta.action =
customer_merged`), its reviews/redemptions/addresses follow, and its own `phone` is cleared.
Customers' "Forgot password" uses the same codes.

**`lat`/`lng` (here and in `orders.delivery_address_snapshot`) are rider-only.** Staff and
managers work off the semantic address — `area_name`, `landmark`, `ghanapost_code` — never the
raw coordinate the customer's device shared at checkout. `OrderResource` (the live dashboard's
JSON payload) only includes `lat`/`lng` when `BranchContext::primaryRoleFor()` resolves the
requesting user's role at the order's branch to `rider`; everyone else — including owner,
manager, and general_manager — gets `null` for both, regardless of what's actually in the
snapshot. This is enforced in the resource, not just hidden in the UI.

## Orders

```
orders
  id, reference, track_token, customer_id, branch_id,
  fulfilment_type (delivery|pickup), status,
  subtotal, discount_total, delivery_fee, tax_total, total,
  payment_method (paystack|cash|momo), payment_status, channel (web|pos),
  promotion_id, delivery_address_snapshot (json),
  rider_id, claimed_at, scheduled_for,
  placed_at, accepted_at, ready_at, dispatched_at,
  delivered_at, cancelled_at, cancellation_reason

order_items
  id, order_id, menu_item_id,
  name_snapshot, unit_price_snapshot, quantity, line_total, is_free, notes

order_item_options
  id, order_item_id, option_id, name_snapshot, price_delta_snapshot, quantity

order_events
  id, order_id, from_status, to_status,
  actor_type, actor_id, shift_id, meta (json), created_at

order_taxes
  id, order_id, name, rate_basis_points, inclusive (bool),
  food_amount, delivery_amount (pesewas)
```

### Tables (the `tables` module, owner 2026-11-20)

```
dining_tables  id, branch_id, name (unique per branch), is_active
table_tabs     id, branch_id, dining_table_id, reference (unique, e.g. YMGS-POS-T-4KQ7),
               opened_by, opened_at, customer_name, customer_phone,
               settled_at, settled_by,
               shift_id (the till that settled it), payment_method (cash|momo),
               payment_reference, total (pesewas, as settled)
orders.table_tab_id      the bill a round is on
print_jobs.table_tab_id  a bill printed by the agent (kind 'bill')
```

`TableTabService`. Eat-in guests order in rounds: each round is an ordinary POS order (pickup,
recorded as cash with `payment_status` pending) on the table's one open bill, sent to the kitchen
straight away; only its kitchen ticket prints, with the table name. Staff make tables as needed
(no fixed set). The bill is settled once — one bill, one payment, by cash or MoMo (a MoMo ID is
required, and goes on the first round's payment) — at this device's till: every round becomes
paid by that method, moves to that till (`orders.shift_id`), and gets an `order_events` row
(`table_tab_settled`); the combined bill prints (`ReceiptService::tabBill()`). Cancelled or
rejected rounds are left off the bill; a bill with nothing left on it just frees the table. A
bill can move to a free table. A till can't close while an open bill holds rounds it took
(shared till: any open bill at the branch). Yes My Shawarma has the switch on.

Owner's follow-ups, 2026-11-20: a branch gets tables 1, 2, 3 the first time it uses tables; tables
can be renamed, and deleted when free (`is_active` false: past bills keep their table; adding the
name again brings it back). Each table keeps its own unsent items (the POS cart is per table,
`PosCartService::forTable()`, session key `pos_cart_table_<id>`; a table with unsent items is
"In use"; going to Tables or Quick sale always lets go of the table, so the two never mix) and its customer
(`table_tabs.customer_*`, saved from a round and used for the next ones). The owner's setting
`pos_mode` (Settings → General, "How the POS works"; `SettingsService::posMode()`): `both`
(default: opens on Tables, Quick sale a tap away), `tables` (every cash/MoMo POS order needs a
table; Bolt Food and freebies need Quick sale) or `quick` (no tables; always, without the module).

**Dine in and bill numbers** (owner, 2026-11-20). `orders.fulfilment_type` gains `dine_in` (POS
only): every table round is dine in, and Quick sale offers it beside Pickup and Delivery (never for
Bolt Food). It follows the pickup lifecycle (ready → dispatched), labelled "Ready to serve" /
"Served"; cash dine in is paid at once like pickup; freebies and WhatsApp orders may be dine in
(never delivery). Each bill has its own number (`table_tabs.reference`: the POS prefix, `-T-`, four
characters): it heads the final receipt; each round's kitchen ticket, receipt, board card, order
page and order-history line show "Bill … · round n of m" (`TableTabService::roundOf()`), and
searching order history for the bill number lists every round.

### Tax (Express POS step 9, the `tax` module)

`TaxService`. The business sets its taxes under Settings → Tax (owner only, `business.manage`):
lines of name + rate (Ghana preset VAT 15%, NHIL 2.5%, GETFund 2.5%, all on the same base),
and whether prices include the tax (`inclusive`) or it's added on top. Only food is taxed, never
the delivery fee (owner, 2026-11-20); `order_taxes.delivery_amount` stays 0. Stored as the
`tax_config` setting (JSON). Charged only with the module on **and** at
least one line; Bolt Food and freebies are never taxed.

- **At the sale** (`OrderCreationService`): `quote()` taxes the food after discounts. Added on top: each line is `round(base × rate)`, added to `total`. Inclusive:
  the tax inside the base at the combined rate, shared by rate (the last line takes the
  rounding); `total` is unchanged. `order_taxes` keeps each line as it was; `tax_total` is all of
  it either way. Later rate changes never touch a placed order.
- **Fee changes** (adjust, arrival, transfer, delivered recompute) call `retotal()`: the new
  fee goes on untaxed; the food tax stays as it was.
- **Reports**: sales are always before tax (`netFood` = subtotal − discount − tax inside the
  prices). `financialSummary()` also returns `till_total` (food with its tax, what a till holds:
  shift cash-up and `tillSales()`) and `tax_total`. A refund's tax share (`refundTax()`: refund
  amount × order tax ÷ order total) comes off tax, not sales, in the Sales statement and Profit.
  Reports → Tax lists tax per line and per day, less tax on refunds completed in the period.
- **Shown on** receipts (browser and ESC/POS, with the business TIN `business_tin`), the order
  page, confirmation, tracking, the POS and checkout running totals (`partials/tax-script`
  mirrors `split()`; the server's figure is the one charged). Added tax shows as lines above
  Total; included tax as "Includes VAT 15%" under it. YMS has the module on but no lines, so
  nothing changes there.

### Snapshotting is non-negotiable

Menu prices and names change. A delivered order must always render exactly what the customer
saw and paid.

**Never join to `menu_items` or `options` to display a historical order.** Read the
`*_snapshot` columns. The foreign keys exist for analytics only.

Same applies to `delivery_address_snapshot` — customers edit saved addresses.

### Other notes

- `reference` is the human-readable order number shown to customers and staff.
- `track_token` is a random 32-char string powering `/track/{token}` with no login.
- `channel` distinguishes web checkout (`web`, the default) from staff-entered counter/phone
  orders (`pos`). For `pos` orders, `order_events`' `actor_type`/`actor_id` on the placement
  row identify the staff member who entered it, not the customer — `OrderCreationService`
  defaults to `'customer'`/the resolved `Customer` id, but a caller may pass an explicit actor.
- Status timestamps are denormalised for reporting speed. `order_events` remains the source
  of truth; if the two disagree, `order_events` wins.
- `is_free` is set only on the synthetic row a `buy_x_get_y_free` promotion grants — see the
  Promotions section below. It's never folded into the paid row it was earned from, so it
  shows distinctly on the receipt/kitchen ticket; `unit_price_snapshot`/`line_total` are both 0
  on that row, but `quantity` is a real count — stock deduction treats it like any other row,
  with no `is_free` check of its own (a free shawarma still consumes real ingredients).
- `users.rider_last_seen_at` (nullable, UTC) is when a rider last used the rider app. It's what
  "logged in" means for rider availability: within `session.lifetime` and at
  `users.current_branch_id`. Written by `MarkRiderSeen`, cleared by rider logout and suspension.
  It replaced reading `sessions.user_id` (2026-11-20). See orders.md's rider assignment section.

## Shifts

```
shifts  id, user_id, branch_id, terminal_id (nullable), started_at, ended_at, ended_by_user_id,
        starting_cash, total_sales, system_sales, opening_note, closing_note, no_expenses

shift_expenses  id, shift_id, description, amount, created_at

terminals  id, branch_id, name (unique per branch), device_token_hash (unique, nullable),
           paired_at, is_active, timestamps

orders.shift_id  (nullable) the till that took the money

printers  id, branch_id, name (unique per branch), role (receipt|kitchen), paper_width (58|80),
          connection (network|usb), address (IP[:port] or Windows printer name), opens_drawer,
          is_active, timestamps
terminals.receipt_printer_id  (nullable) a counter's receipt printer

users.staff_code  (nullable, unique) "YMS-0042" — till staff's counter sign-in ID (step 7b)
users.pin         (nullable) hashed like a password; set by a manager
```

**Counters (Express POS step 7a, owner 2026-11-15).** A branch with no counters (`terminals`)
works exactly as below: one shared shift. Once it has counters, each counter has a till of its
own — a shift with `terminal_id` set, its own float, sales and cash-up — and several are open at
once. A device becomes a counter when a manager sets it up (Settings → Counters,
`CounterController`, `settings.manage`): the device keeps a random secret in the long-lived
`express_counter` cookie, the counter keeps only its SHA-256. `CounterService::current()` reads
it per request. With counters:

- POS sales are taken only on a counter (`CounterService::canTakeSalesHere()`, checked in
  `PosController` and `OrderCreationService`); other devices see "This device isn't a counter".
- `ShiftService::activeForBranch()` means "this device's counter's till" — none on a non-counter
  device or in a queued job — so every caller (order events, the forced shift start, the branch
  lock) follows without knowing about counters.
- `orders.shift_id`: a POS order gets its counter's till at placement; a web order gets the till
  that accepts it (`OrderStateMachine`, owner's choice), or none if accepted on a non-counter
  device. Set in shared mode too (the shared shift).
- A till's system sales are `OrderReportService::tillSales()` — its own orders, net of refunds —
  not the branch's sales since it opened.
- The first counter can't be added while the branch's shared shift is open; a counter with an
  open till can't be switched off.

**Printing (Express POS step 8a, owner 2026-11-15).** Settings → Printers (`PrinterController`,
`settings.manage`) lists a branch's receipt and kitchen printers. `PrinterService` decides which:
a counter's own receipt printer, else the branch's first; every active kitchen printer.
`ReceiptService` builds what a receipt and a kitchen ticket say (business name and logo, branch,
items, totals, payment, the Business profile's receipt message; the ticket leads with the
reference's short code and has no prices) — for the browser print pages (`print/receipt`,
`print/kitchen`, `PrintController`, sized to 58 or 80 mm) now and the print agent's ESC/POS in 8b.
**Print agent (step 8b).** `print_agents` (branch, name, `token_hash`, a one-time
`pairing_code_hash` + `pairing_expires_at`, `last_seen_at`) and `print_jobs` (branch, printer,
order, kind receipt|kitchen|drawer, status pending|sent|printed|failed, attempts, error,
requested_by, claimed_at, printed_at). The agent (`print-agent/`, Go, Windows) connects with a
code from the Printers page (`PrintAgentService`, `/api/print-agent/connect`), then every two
seconds collects jobs (`PrintJobService::claim()`, ESC/POS from `EscPosRenderer`) and reports each
(`/api/print-agent/jobs/{id}`); a job never confirmed is offered again after two minutes, up to
three tries. Jobs are queued only while the branch's agent is online (seen in the last 60 s) — a
POS sale queues receipt, kitchen ticket(s) and, for cash with a drawer printer, a drawer kick;
accepting queues kitchen tickets; Print buttons queue reprints — and the response's
`printed_by_agent` / `queued` tells the page whether to print through the browser instead.
Failed receipts and tickets show on the order board (`print_failures`) until reprinted. Each printer on
the Printers page has "Print a test page" (`kind` test, no order; the page polls its status, or
prints a browser test page with no agent on); test pages never show on the board. Asking for a
connection code again for a not-yet-connected agent of the same name reuses it.

In 8a printing goes through the acting device's browser (`partials/print-script`, a hidden
frame): the receipt and kitchen ticket after a POS sale, the kitchen ticket on accept, and Print
buttons on the order page and board cards for reprints. A branch with no printers prints nothing
and shows no buttons. The cash drawer waits for the agent.

One open shift per branch at a time, not one per staff member — `user_id` is who opened it,
`ended_by_user_id` who closed it, and they may well be different people. A second staff member
logging in while a branch's shift is already open joins it rather than getting one of their own
(`ShiftService::start()` returns the existing row unchanged on a second call for the same
branch) — reaching the dashboard, accepting/advancing orders, and ending the shared shift are
all available to them exactly as if they'd opened it themselves. `BranchSelectionController`'s
shift lock (see orders.md) is keyed the same way: the lock belongs to the branch's open shift,
not to whoever happens to have started it.

Orders attribute to a shift, not only a user. Terminals get shared between staff; the shift
makes handover explicit and makes "which shift had four cancellations" answerable — per
individual action, that's still `order_events.actor_id`, not the shift; the shift groups a
branch's orders into an operational session, it doesn't by itself say who served what.

`starting_cash` and `total_sales` are two independent facts, never combined:

- `starting_cash` — the float given to make change at the start of the session. It exists
  purely as a record that "x amount was available at the start" — it is never sales revenue
  and must never be added to, subtracted from, or otherwise combined with `total_sales` in any
  calculation or report. Optional for every role — capturing it is a courtesy, not a
  requirement.
- `total_sales` — what was actually sold during the shift, entered by the person ending it.
  Required of everyone who ends a shift (`ShiftController::end()`), and can never be entered
  below `system_sales` (revenue recorded from `started_at` to the moment of ending, this shift's
  branch only — `ShiftController::systemSalesForShift()`, via `OrderReportService::
  financialSummary()`) — an amount above it is accepted and shown as "Extra" in the Today
  report rather than silently dropped. Scoped to the shift, not the calendar day: two shifts on
  the same day each start back at 0, so starting a new shift right after ending one is never
  rejected for "under-reporting" against sales that actually belonged to the shift before it.

Both are `unsignedBigInteger` pesewas, both nullable at the column level — "required" is an
application-layer rule (`ShiftController`), not a schema one.

`shift_expenses` is an immutable ledger, same shape as `order_events`/`stock_movements` —
`amount` in pesewas, `created_at` only, no `updated_at`, reached only through `shift_id` (no
`branch_id` of its own). Ending a shift requires either at least one expense row (`description`
+ a positive `amount`, both mandatory per row) or `shifts.no_expenses` explicitly set — the
latter is a genuine "I confirm there were none today," kept visually distinct in the Today
report from a shift that simply predates this feature (both show zero rows, but only one set
the flag). The Today report's "Net" column is `total_sales` minus the sum of that shift's
`shift_expenses`, shown as-is rather than floored at zero.

Since the market list (below), each shift close's expenses are **also** written as a pending
`market_lists` row (`shift_id` set) — `shift_expenses` itself is unchanged and still drives the
Today report's per-shift Net, but every money report (sales statement, Expenses tab, Profit)
reads the market list only, so nothing is deducted twice.

## Market list

```
expense_categories  id, name (unique), keywords (json), sort_order, is_active
market_lists        id, branch_id, purchased_on (date), recorded_by, recorder_role,
                    shift_id (nullable, unique), status (pending|needs_changes|approved),
                    total, receipt_path (nullable), receipt_viewed_at (nullable), note,
                    reviewed_by, reviewed_at,
                    review_note, timestamps
market_list_items   id, market_list_id, expense_category_id, description,
                    quantity (decimal 10,2, nullable), unit (nullable), amount, timestamps
market_list_events  id, market_list_id, actor_id (nullable), action, note, created_at
```

Every purchase and expense (owner, 2026-11-11), recorded by staff/manager/GM/owner/stock_manager
(`MarketListService`). Branch-owned (`BranchScope`; route binding bypasses it like `Order`, the
policy checks the list's own branch). Only `approved` lists count anywhere — sales statement Net
sales, the Expenses tab (default filter) and the Profit tab — always by `purchased_on`, the
Africa/Accra date of purchase, never the approval date. Approval rules live in
`MarketListService`/`MarketListPolicy` (see permissions.md's "Market list"). Approved lists are
locked. A pending or sent-back list can be deleted outright (owner, 2026-11-12; see
permissions.md's "Market list") — no "cancelled" status; `market_list_events` is the immutable history (submitted, edited, resubmitted,
sent_back, approved, auto_approved, converted). `total` is denormalised from the items, rewritten
on every edit.

`expense_categories` are the "kinds" reports group by (Chicken, Transport, … Others), first filled
from `database/seeders/data/expense_categories.php` by its migration, then managed from Market
list → Manage kinds (`ExpenseKindService`, `market_lists.approve`: owner/GM/manager): add, rename,
reorder, edit keywords, hide/show. Others can't be renamed or hidden and always sorts last. A
hidden kind isn't offered or suggested, but stays on past items (and selectable on lists already
using it). After a kind gains keywords, items still in Others that now match can be moved across,
approved lists included; each touched list logs a `kind_changed` event. `ExpenseKindMatcher` suggests one
from the description — longest keyword at the start of a word wins, else Others; the form runs
the same rule in the browser. Staff can change it and the approver can correct it while
approving. The Profit tab sums `quantity` per kind only when every item shares one unit.

`receipt_path` is on the private `local` disk like damage photos, served only through
`MarketListController::receipt()`. Evidence photos are deleted once they've done their job
(owner, 2026-11-24, over the recommendation to keep receipts as tax records): a reviewer's first
look (someone who could approve it, never the recorder) sets `receipt_viewed_at`, and 24 hours
after both that and approval, the hourly `market-lists:delete-expired-receipts` deletes the file
and nulls `receipt_path`. The list, items and amounts stay.

Shift expenses from before the market list were converted once into approved lists
(`2026_11_11_100300_convert_shift_expenses_to_market_lists`, `actor_id` null, event `converted`).

The Profit tab (`ProfitReportService`): sales (the statement's own definition, Bolt Food
excluded) − completed refunds − approved purchases, per day/week/month/year, with Bolt Food as a
separate line and a "profit incl. Bolt Food" total labelled before Bolt's commission (owner,
2026-11-11). Pending and sent-back lists are shown as "awaiting approval", never counted.

## Freebies and WhatsApp group orders

```
orders                + source (nullable; 'whatsapp')
complimentary_orders  id, order_id (unique), recipient_type (customer|staff), recipient_user_id,
                      recipient_name, reason, status (pending|approved|rejected),
                      recorded_by, recorder_role, reviewed_by, reviewed_at, review_note
```

Owner, 2026-11-14, both POS-only and pickup-only:

- **Freebies** — payment_method `complimentary` (`Order::COMPLIMENTARY`): food given free to a
  customer or staff member. `subtotal` is the menu value given away, `discount_total` equals it,
  `total` is 0; status `paid` immediately; stock is still used. In
  `Order::EXCLUDED_FROM_SALES_PAYMENT_METHODS` alongside Bolt Food, so every sales figure, the
  till check and Profit leave it out — code that means "Bolt Food" must test `Order::BOLT_FOOD`,
  never that list. Never gets a promotion. `complimentary_orders` records who and why and the
  approval (`FreebieService`, market list tier rule; see permissions.md's "Freebies"); a
  rejected freebie stays out of sales, flagged against its giver. Reference prefix YMGS-FREE.
- **WhatsApp group orders** — `orders.source = 'whatsapp'`: `SettingsService::WHATSAPP_REWARD_AMOUNT`
  (GH₵10) off the food only (never drinks, `PromotionService::foodSubtotal()`), never more than
  the food, held in `discount_total` (no `promotion_id`) so "sales = subtotal − discount" already
  reflects it. Cash or MoMo only. On a promotion day the order keeps the promotion instead when it
  actually earns something from it, otherwise still gets the reward. Reference prefix YMGS-WA.

Freebies & rewards (`FreebieController`, `FreebieReportService`) lists freebies with value,
recipient, reason, giver and status, with breakdowns, and totals the WhatsApp rewards.

## Delivery areas

```
delivery_areas  id, name (unique), is_active
```

Replaces the earlier per-branch, radius/fee-per-zone `delivery_zones` design (never used in
production — dropped with zero rows). `delivery_areas` is now just a shared, named-area label
shown in the rider's dropdown ("this delivery is headed to Amasaman") — it plays no part in
pricing or branch routing. `$data->branchId` is assumed already resolved by the caller before
`OrderCreationService::create()` runs; there is no cross-branch routing-by-coordinate.

Delivery pricing is continuous, not zone-based: haversine distance from the branch to the
customer's shared location, times a flat rate per km, rounded to the nearest whole cedi and
floored at a minimum fee — no fractional-cedi change, and never cheaper than the floor
regardless of distance — see `App\Services\Delivery\DeliveryFeeCalculator`. The rate per km,
the minimum fee and the unrelated minimum order for delivery (a minimum cart subtotal, checked in
`OrderCreationService`) are each business's settings — `delivery_rate_per_km`,
`delivery_minimum_fee`, `delivery_minimum_order` in pesewas, Settings → General → Delivery fees,
shown only with the Delivery module on. Unset, the calculator's constants apply (GH₵5 / GH₵10 /
GH₵20, Yes My Shawarma's values, which `2026_11_15_150000_fill_delivery_fee_settings` also
stored for it). Read them through `ratePerKm()`, `minimumFee()`, `minimumOrderTotal()`, never the
constants.

## Payments

```
payments  id, order_id, provider, provider_reference,
          amount, currency, status, raw_payload (json), verified_at
```

`provider_reference` is unique — it is the idempotency key for webhook retries.

## Refunds

```
refunds  id, order_id, branch_id, amount, reason, status (pending|approved|denied|completed),
         requested_by, reviewed_by, reviewed_at, review_note,
         completed_by, completed_at, provider_reference
```

Branch-owned (its own `branch_id`, covered by the branch global scope — not reached only
through `order_id`). See payments.md's Refunds section for the request → approve → complete
workflow and why this never touches `orders.status`. `amount` can be less than `orders.total`
(partial refund) and an order can have more than one `refunds` row over time — the refundable
remainder is `orders.total` minus every `completed` refund against it.

## Damage reports

```
damage_reports  id, branch_id, order_id (nullable), stock_item_id (nullable),
                reported_by, reporter_role, description, photo_path (nullable),
                photo_viewed_at (nullable), status (pending|approved|denied),
                reviewed_by, reviewed_at, review_note
```

A rider finds damage while delivering an order (`order_id` set), or staff finds a damaged item
not tied to any specific order (`order_id` null, `stock_item_id` optionally set when it's about
stock rather than e.g. equipment) — either way, one record, reviewed by manager/general_manager/
owner (`damage_reports.review`, same equal-tier shape as `orders.refund`). Approving is an
acknowledgement only — no automatic stock deduction or financial consequence, a deliberate v1
scope decision (`DamageReportService`).

`photo_path` lives on the **private** `local` disk (`config/filesystems.php`), never the public
one branch/menu images use, and is served only through `DamageReportController::photo()`
(`DamageReportPolicy::viewPhoto()` — the reviewer tier, or the original reporter seeing their
own submission back). The first time an actual *reviewer* opens it, `photo_viewed_at` is set
(`DamageReportService::markPhotoViewed()` — the reporter viewing their own photo never counts);
24 hours after both that and the decision (approved or denied, `reviewed_at`; owner,
2026-11-24), the scheduled `damage-reports:delete-expired-photos` command (`routes/console.php`,
hourly) deletes the file and nulls `photo_path`, but the row itself stays permanently, same as
every other audit table in this app outliving the artifact it was about. A pending report, or one
whose photo has never been viewed, is never touched, however old it gets.

## Image uploads

`App\Services\Media\ImageRules::SLOTS` (owner, 2026-11-24) defines every upload once: shape,
best and minimum pixels, formats, largest file (4 MB; logo 2 MB, icon 1 MB). It gives the
validation rules and plain-language messages, the `<x-image-upload>` field (rules shown, checked
in the browser, cropped previews), Help → Image sizes, and `shrink()`, which brings a photo down
to its best size (and the right way up) as it's stored. Any shape is accepted and cropped from
the centre; below the minimum is refused. Server: each Express POS PHP pool allows 5 MB per file
(`php_admin_value`, `deploy/new-install.sh`), so the app's own message always shows.

## Errors

One standard (owner, 2026-11-24): the field at fault outlined in a fixed red (never the business's
accent), its message under it, every mistake listed at the top (`<x-error-summary>`, or
`resources/js/form-feedback.js` adds one), the page opened at the first. Messages say what's wrong
and how to fix it (`lang/en/validation.php`). Calls from live screens show
`window.failureMessage()` / `window.explainError()` instead of a bare "Action failed.".

## Promotions

```
promotions             id, code, type (percentage|fixed|buy_x_get_y_free), value,
                       buy_quantity, free_quantity, free_menu_item_id (FK
                       menu_items, nullOnDelete), min_order_total,
                       starts_at, ends_at, recurring_days, is_automatic,
                       banner_headline, banner_image_path,
                       max_redemptions, max_per_customer, is_active
promotion_branch       promotion_id, branch_id
promotion_redemptions  id, promotion_id, order_id, customer_id, amount_discounted
```

Do not add a promo type beyond these three without being asked — `buy_x_get_y_free` was
itself flagged and approved mid-project (CLAUDE.md's "Resolved, no longer open" note), not
assumed.

`buy_quantity`/`free_quantity` are only meaningful for `type === 'buy_x_get_y_free'` — `value`
stays `0` (the column is `NOT NULL`) and unused for that type. **`buy_quantity` is how many
qualifying items the customer pays for per grant, not a total group size** — "buy 2 get 1 free"
is `buy_quantity=2, free_quantity=1`, not 3. Owner's rule (2026-11-06): qualifying items are
everything except drinks (categories with `is_beverage`), mixed freely across items, and the
giveaway is the promotion's own `free_menu_item_id`, always plain (Yes My Shawarma's is Chicken
Shawarma) — 2x Signature earns a Chicken Shawarma, not a third Signature. The free item is
required on the form for this type; a promotion without one (or whose item is inactive) gives
nothing away and reports the problem to Sentry. Add-on options are never free. `PromotionService::freeUnitsForQuantity()` computes
`floor(paidQuantity / buy_quantity) * free_quantity`, repeating per group rather than capping at
one freebie per order (paying for 4 grants 2, not 1). A `buy_x_get_y_free` promotion is always
`is_automatic` — enforced in `Store`/`UpdatePromotionRequest` — since it has no code-entry path
that could ever grant it (see below).

Rather than reducing a price, `buy_x_get_y_free` grants a genuinely separate, zero-priced
`order_items` row (`is_free`) — visible as its own line in the cart, checkout, POS, and the
receipt/kitchen ticket, not a generic "Discount: -GH₵X" figure. `PromotionService::
appendFreeLines()` is the one place this row gets built — grouped by `menu_item_id` (not by
cart line, since the same item can be split across several lines with different options) and
priced at 0 with no options of its own (a free unit's own chosen options still bill in full on
whichever paid line earned it — the free row itself is always the plain base item). Called
identically by `CartService::summary()` (so the free line shows up — and recalculates — the
moment it's earned, purely a view-time augmentation, never written back into the stored cart)
and `OrderCreationService::create()` (so the same row becomes the real `order_items` entry).
Because of this, `orders.discount_total` is always `0` for this type — `subtotal`/`total`
already exclude the free unit's value entirely, since `priceItems()` only ever prices what the
customer actually submitted; the free row is pure addition, not a reduction. The redemption
ledger (`promotion_redemptions.amount_discounted`) still records the free unit's full value
regardless, since "how much did we give away" shouldn't depend on how the order's own columns
happen to be structured.

`recurring_days` (nullable JSON array of weekday ints, Carbon's own numbering — 0=Sunday..
6=Saturday, matching `menu_item_schedules`) and `is_automatic` (boolean) together drive a
promotion that applies with **no code at all** — `PromotionService::findActiveAutomatic()`
finds the one such promotion (if any) active for a branch today, Africa/Accra local. At most
one is ever returned: `orders.promotion_id` only ever holds a single promotion, so an automatic
one always takes that slot and the checkout/POS UI hides coupon-code entry entirely on a day
one applies — `validate()` itself also rejects an automatic promotion's own `code` if it's
somehow submitted manually, since that code exists only to satisfy the column's uniqueness, not
to be typed in. Never applies to a `payment_method === 'bolt_food'` order, the same blanket
exclusion `Order::EXCLUDED_FROM_SALES_PAYMENT_METHODS` already applies to sales reporting —
Bolt Food orders are settled entirely on Bolt's own platform; in POS specifically, the free
line/discount preview is computed before payment_method is necessarily final (it's a radio
alongside the cart, not a separate step), so it assumes non-Bolt-Food and the page itself hides
it client-side the moment Bolt Food is actually selected — `OrderCreationService::create()` is
still what authoritatively excludes it regardless of what the preview showed. A promotion with
no branch rows (every branch) is the only kind `findActiveAutomatic()` can match when called
with no branch at all (the homepage banner, before a customer has picked one) — a branch-
restricted automatic promotion only ever shows once a branch is actually selected.

`banner_headline`/`banner_image_path` drive the homepage banner shown ahead of the normal hero
slider on a day an automatic promotion is active (`HomeController::index()`) — kept on the same
row as the discount itself so the banner and the live discount can never disagree about whether
today counts.

## SMS broadcasts

```
sms_broadcasts            id, message, branch_id (nullable; older broadcasts), audience (json), status,
                          scheduled_at, recipient_count, sent_count, failed_count,
                          created_by, started_at, completed_at
sms_broadcast_recipients  id, sms_broadcast_id, customer_id, phone, opt_out_code (unique),
                          status, error, sent_at
```

Customers → SMS broadcasts (`customers.broadcast`: general_manager, owner). Owner decision
(2026-10-18): broadcasts go to **every customer with a valid phone who hasn't opted out** —
`marketing_opted_out_at` is null — not to `marketing_opt_in`, which nothing collects. Each SMS
ends with a personal `/stop/{opt_out_code}` link; the GET only asks, the POST opts out (link
previews fetch GETs). Order SMS ignore the opt-out.

No stored contact list: `SmsBroadcastService::audience()` reads `customers` live when a broadcast
starts, normalising and de-duplicating numbers then. **"Send to" is ticks** (owner, 2026-11-20),
stored in `audience` as `{all, branches, uploaded}` and combined into one list, so a number on
two lists gets one SMS:
- **All customers**: anyone who has ordered or has an account. Uploaded contacts who have done
  neither are left out. Before 2026-11-20 they were included; the owner reversed that.
- **Customers who ordered from (branch)**: one tick per branch.
- **Uploaded contacts**: `customers.imported_at` set.
A broadcast from before the ticks has `audience` null. `SmsBroadcast::selection()` reads its
`branch_id` as one branch, or with none, as all customers plus uploaded contacts (what it meant
then). Status: `scheduled -> sending -> sent`, or `scheduled -> cancelled`. "Send
now" is just `scheduled_at = now`. `sms:send-due-broadcasts` (every minute) claims due rows,
snapshots recipients, and queues `SendSmsBroadcastBatch` for every broadcast still sending; each
job sends for up to 40s, so only `pending` recipients are ever texted and a dead job resumes.
No frequency limit: the original one-per-7-days rule was removed at the owner's request
(2026-10-21) — broadcasts can go any day, any time.

Past broadcasts (owner, 2026-11-20). These are for broadcasts only; order SMS keep their own
three automatic tries (`SendSms`):
- **Retry failed** (`SmsBroadcastService::retryFailed()`, a sent broadcast with failures) puts that
  broadcast's `failed` recipients back to `pending` with their same opt-out codes, leaving out
  anyone opted out since, and sets the broadcast back to `sending`. The next minute's run sends
  them like any broadcast still sending.
- **Resend** (`resend()`, sent broadcasts only) is a new broadcast with the same message and
  ticked lists, sent now to today's audience with new codes.
- **Copy** only puts the message and ticked lists back in the compose form.

## Visitor tracking

```
visitor_sessions  id, token (unique), ip_address, user_agent, referrer,
                  branch_id, order_id (unique), created_at, updated_at
page_views        id, visitor_session_id, path, duration_seconds, viewed_at
```

Anonymous, cookie-based, customer-site-only (`TrackVisitorSession`, attached only to the public
route group — never staff/POS/rider). `token` is a random value handed out as the `visitor_token`
cookie; `created_at`/`updated_at` are first-seen/last-seen. `branch_id`/`order_id` stay null
until the session converts (its first order — `whereNull('order_id')` guards against
re-attributing an already-converted session to a second order).

`ip_address`/`user_agent`/`referrer` are set once, at row creation, from the request that
started the session — never overwritten by a later visit from the same returning token, since
they describe how the visit began. `page_views` is one row per GET request in the tracked
group; `duration_seconds` starts null and is filled in later by a `sendBeacon()` call fired as
the visitor leaves the page (`customer.blade.php`), so it stays null if the beacon never lands.

All of this is gated on the Cookie Policy's consent choice: a `cookie_consent=decline` cookie
(set via `PolicyController::updateCookieConsent`) stops `TrackVisitorSession` from recording
anything at all for that request, and forgets an existing `visitor_token` cookie the moment
someone declines.

## Stock

```
stock_items      id, branch_id, name, unit, quantity (decimal 10,2),
                 low_stock_threshold (decimal 10,2), low_stock_alerted_at,
                 created_by (-> users), timestamps
stock_movements  id, stock_item_id, type (restock|sale), quantity (decimal 10,2),
                 actor_id (-> users), shift_id (nullable -> shifts), note, created_at
```

Branch-owned (`BranchScope`, like every other branch-owned table). `stock_items.quantity` is a
denormalised running total — `stock_movements` is the source of truth, same relationship as
`orders`/`order_events`. Every quantity change goes through `StockService::restock()`,
`recordSale()`, or `recordAutomaticConsumption()`, all three of which write a matching
`stock_movements` row before updating the total, so the two can never drift; nothing else may
write `stock_items.quantity` directly. `stock_movements` carries no `branch_id` of its own
(reached only via `stock_item_id`), same as `order_events` has none of its own. `actor_id` is
required, not nullable — every stock change must be attributable, no system-authored rows exist
here the way `order_events` allows for escalation (even automatic recipe deduction attributes
to the staff member who accepted the order — see below).

`low_stock_alerted_at` de-bounces the owner SMS (`StockAlertNotifier`): set the moment quantity
crosses below `low_stock_threshold`, cleared by `restock()` once quantity is back at/above
threshold. Without it, every subsequent sale while already low would re-send the same alert.
`recordAutomaticConsumption()` can push quantity negative (deliberately never blocks an order
over a stock-tracking gap) — `isLowStock()` already treats any quantity below threshold as low,
negative included, so this reuses the exact same alert path with no separate "went negative"
case.

See `.claude/rules/permissions.md`'s "Stock management" section for who can do what.

### Recipes and stock deduction

```
menu_item_recipe_items  id, branch_id, source_type (menu_item|option),
                        source_menu_item_id, source_option_id, stock_item_id,
                        quantity (decimal 10,2), timestamps
```

What one unit of a menu item — or a customer-chosen option — consumes from a branch's own
stock, staff-configured (per branch, not globally) from each menu item's edit page and each
option's own recipe panel on the option-groups edit page. **Per-branch, not shared**: unlike
`menu_item_components` (which decomposes a combo into other `menu_items`/`options` purely for
sales-reporting categorisation), this points at an actual `stock_item_id` — and `stock_items`
are themselves per-branch with no shared ingredient catalog anywhere in this app, so a recipe
has to say "at this branch" to know which row it means. Exactly one of `source_menu_item_id`/
`source_option_id` is set, same validation-not-DB-constraint shape as `menu_item_components`.
A unique index on `(branch_id, source_type, source_menu_item_id, source_option_id,
stock_item_id)` stops the same stock item being added twice to the same recipe.

An item or option with no rows configured simply never touches stock when ordered — this was
deliberately not built as a day-one requirement (see CLAUDE.md's resolved "Inventory or stock
depletion" note) and is opt-in per item/branch rather than retroactively assumed for every
existing menu item.

`RecipeStockService` (`App\Services\Stock`) resolves what an order actually consumes, mirroring
`MenuPricingService`'s own per-unit-vs-fixed-for-the-line split exactly: a menu item's own
recipe, and a single-select option's, both scale by the order item's quantity; a multi-select
option's recipe is fixed for the whole line (its own `order_item_options.quantity`), never
further multiplied by the item's quantity — same reasoning as pricing itself, "extra cheese x2"
means 2, not 2 per unit.

Deduction and reversal are driven entirely by `OrderStateMachine::transition()`, never called
directly by a controller:

- **Deducted the moment an order reaches `accepted`** — not `paid`, since that's the point
  staff (the transition's actor, always a real user for this one) actually commits the kitchen
  to making it.
- **Reversed only if cancelled while still `accepted`** — i.e. `from === 'accepted'`. Once
  `preparing` has started the food was likely actually made, so a later cancellation leaves
  stock deducted on purpose rather than incorrectly restoring ingredients that were really used
  and wasted. `rejected` never needs reversal logic at all: it's reachable only directly from
  `paid` (never from `accepted`), so a rejected order never had stock deducted in the first
  place.
- Never blocks an order over insufficient stock — `recordAutomaticConsumption()` lets quantity
  go negative and relies on the existing low-stock alert to surface it, rather than refusing to
  accept a real order because this system's own count might be stale.

## Pages per user (owner, 2026-11-28)

```
user_page_access  id, user_id (FK cascade), page varchar(40), allowed bool, set_by (nullable FK users),
                  timestamps; unique (user_id, page)
```

Only where a person differs from their role: a page added (`allowed`) or taken away. No row, the role
decides. See permissions.md's "Pages per user".

## Dark mode (owner, 2026-11-29)

```
users.appearance  varchar(5) nullable: 'light' | 'dark'; empty = the business's default
```

The business's default is the `appearance` setting (no setting = light), chosen at onboarding
(`expresspos:new-client --appearance`, provision.sh's 22nd value) and changed in Business profile.
Each person's own switch (menu under their name, staff and riders) saves to `users.appearance`;
choosing what the business already uses clears it. `AppearanceService`; the staff and rider
layouts put `class="dark"` on `<html>`; app.css's "Dark mode" block turns the staff screens'
colour classes charcoal (screen only). Receipts, printouts, PDFs, the customer site and the
sign-in page stay light. A new colour class on a staff screen needs its line in that block.

## Display choices (owner, 2026-11-30)

```
users.display_choices  json nullable: {"availability": "small", "products": "list", "till": "large"}
```

Large tiles, small tiles or a list on Item availability, the Menu Editor / Products list and a
restaurant's till, per person, on every device (`DisplayChoiceService`, `components/display-choice`,
`PUT /display-choices`). A screen missing means today's display: large tiles, or a shop's or
pharmacy's product table for "products". Choosing a screen's usual display removes its key.
Switching never reloads the page (the till keeps its order); the save goes in the background.

## Navigation (owner, 2026-11-30)

- **Products / Menu Editor, Stock (a pharmacy's or shop's) and Settings** are one sidebar link each,
  like Reports and invoices: it opens the first tab this person may see, and the app layout draws the
  tab strip on every page of the section (`App\Services\Navigation\SectionTabs`, one list per
  section in the old sidebar order, each tab with its old permission/module check;
  `components/section-tabs`). A new page in a section: add its route to that section's tab `active`.
- **"← Back to …"** on inner pages (create, edit, show, history…): `BackLinks` maps the route to its
  list; the layout draws it above the heading (`components/back-link`). Website content's pages,
  the market list and an order keep their own.
- **Top bar** (staff and rider layouts, phone and desktop, `components/topbar-tools`): the dark mode
  sun/moon button (`appearance-toggle`; no longer in the user card) and, with the **Alert bell**
  module (`alert_bell`, any business; on for Yes My Shawarma by its migration), the bell.
- **Needs attention** (`AttentionService`; the Dashboard panel and the bell's list, cached a minute
  per person for the bell): refunds, market lists, freebies and damage reports to approve; website
  orders not accepted; failed prints; insurance claims to submit; credit owed over 30 days; tills
  left open from an earlier day. Each person sees what they can act on, at their branches (an
  owner every branch). Stock and expiry keep their own panel.

## Settings

```
settings  id, key (unique), value (text, nullable)
```

General-purpose key-value store for admin-editable business configuration
(`App\Services\Settings\SettingsService`, reached via the "Settings" sidebar item —
`settings.manage`, owner/manager/general_manager per permissions.md). Not branch-owned, so it's
exempt from the branch global scope.

Current keys:

- `order_reference_prefix_pos`, `order_reference_prefix_web`, `order_reference_prefix_bolt_food`
  — the prefix `OrderCreationService::generateReference()` uses (default `YMGS-POS`/`YMGS-WEB`/
  `YMGS-BOLT` when unset, so a fresh install needs no seeding). Bolt Food orders are always
  channel `pos` (payments.md) but get their own prefix — checked before the plain POS case, or
  they'd be indistinguishable from a real in-house sale on sight. The reference itself is
  `{prefix}-{6-character random code}` — letters/digits only, ambiguous characters (0/O, 1/I/L)
  excluded, same alphabet as `UserManagementService`'s temporary passwords, since this is
  another value read off a screen or receipt and typed back in by hand. Changing a prefix only
  affects orders placed after the change; existing `orders.reference` values are never
  rewritten.
- **Business profile** (Express POS step 2a, `BusinessProfile`, owner-only page): `business_name`
  (also fed into `config('app.name')` at boot), `business_legal_name`, `business_tagline`,
  `business_public_emails`, `business_contact_recipients` (comma lists), `business_instagram_url`
  / `_facebook_url` / `_tiktok_url`, `business_logo_path` and `business_icon_path` (public disk,
  `business/`), `business_main_branch_id` (heads all-branch reports; falls back to the first
  branch), and six brand colours `brand_primary(_light|_dark)` / `brand_accent(_light|_dark)`
  that the stylesheet reads as CSS variables (`partials/brand-head`, tailwind.config.js). A fresh
  install starts neutral (no logo: the name shows as text); Yes My Shawarma's values were copied in
  by `2026_11_15_100000_fill_business_profile`, which only fills an install that already has
  orders and never overwrites an existing setting. Order reference prefixes default to neutral
  POS / WEB / BOLT / WA / FREE (`SettingsService::DEFAULT_PREFIXES`); Yes My Shawarma's YMGS-*
  are stored settings.
- `home_menu_sliders` — the home page strips as JSON `[{title, slugs[]}]`, edited under Website
  content → Home page strips (`HomeStripService`); unset = one strip per active category.
- **Module switches** (Express POS step 3, `ModuleService`, owner-only Modules page):
  `module_<key>` = `'1'` / `'0'` for website, paystack, delivery, bolt_food, promotions,
  whatsapp_reward, freebies, market_list, stock, sms, refunds, reviews, tax. No row = off on a real
  install (`config/modules.php`); Yes My Shawarma's are all stored on by
  `2026_11_15_130000_switch_on_every_module` (installs with orders only). Data belonging to a
  switched-off module is kept, never deleted.
- **Location and food** (Business profile, step 2c): `business_city`, `business_region`,
  `business_cuisines` (comma list) — Google's Restaurant data, the `:city` placeholder, the
  menu-item search snippet and the weekly sales report. Empty on a new install.
- **About page** (Website content, step 2c): `about_mission`, `about_vision`,
  `about_founded_year` (shows "years of operation"), `about_customers_label` ("5,000+").
- **Tax** (step 9): `tax_config` (see Orders → Tax) and `business_tin` (Business profile).
- `paystack_enabled` — removed in Express POS step 3b; now the Paystack module switch
  (`module_paystack`, payments.md's "Paystack on/off" section).

## Website content

```
site_pages  id, slug (unique), title, meta_title, meta_description (500), body (longText,
            Markdown), timestamps — all but slug nullable
faq_items   id, question, answer (text), sort_order, timestamps
```

Express POS step 2c. The customer website's own words, edited under Settings → Website content
(`SitePageManagementController`, `FaqItemManagementController`; `content.manage`, owner and
general manager). `SitePageService::PAGES` lists the slugs — home, menu, menu-item, branches,
branch, contact, reviews, faq, about, terms, refunds, privacy, cookies, default (the description
for every page without its own) and llms — and the placeholders each fills in (`:name` and
`:city` everywhere; `:branches`, `:branch`, `:area`, `:address`, `:phone`, `:item`, `:url` per
page). A missing row or empty field falls back to plain wording built from the business name.
Bodies are rendered by `Str::markdown` with raw HTML escaped and unsafe links dropped, plus
league/commonmark's Attributes extension for `{#anchor}` heading ids; placeholder values typed
elsewhere (a branch address) are escaped so they're never read as Markdown.

**Website look** (owner, 2026-11-24): the `website_theme` setting — `classic` (the default, and
what any unknown value reads as), `photo` or `onepage` — chosen under Website content → Website
look (`WebsiteThemeController`, `content.manage`) or at onboarding (`expresspos:new-client
--theme`). `WebsiteThemeService::view()` swaps in `resources/views/themes/<theme>/…` for the home
page, menu and item page (and the layout includes `themes/<theme>/header`); everything else is
one shared page whose headings take the theme's font (`--font-heading`, app.css). Theme-only
home data comes from `ThemeHomeService`. A preview is a signed `?theme_preview=` link, valid an
hour, kept in that browser's session only (`PreviewWebsiteTheme` middleware). Home page strips
only show on Classic.

About, FAQ and the four policies (`OPTIONAL_PAGES`) only exist once something is written —
otherwise they answer 404 and the header, footer, cookie notice, sitemap and llms.txt don't link
them. Yes My Shawarma's content (`database/seeders/data/site_content.php`) was copied in by
`2026_11_15_120000_create_site_pages_and_faq_items`, only on an install with orders, never over
existing rows.

## Push subscriptions

```
push_subscriptions  id, user_id, endpoint (unique), public_key, auth_token
```

See realtime.md's "Web Push" section. One row per subscribed browser/device, not per user —
`endpoint` (the browser's own push-service URL) is the natural identity, so the same person on
a phone and a tablet gets two rows, and re-subscribing an already-known browser updates its row
in place rather than duplicating it. `endpoint` is a plain `string(512)`, not `text` — MySQL
can't put a unique index on a TEXT column without a prefix length, and real endpoints are well
under that. Never branch-owned: a subscription belongs to a user's own device, not a branch,
and `NewOrderPushNotifier` targets recipients by role/branch through `users`, not through this
table directly.
