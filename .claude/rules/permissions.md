---
paths:
  - "app/Policies/**"
  - "app/Http/Middleware/**"
  - "routes/**"
  - "app/Providers/**"
---

# Roles and permissions

Uses `spatie/laravel-permission` with **teams enabled, where team = branch**.

Roles are always resolved in the context of a branch. A user may hold different roles at
different branches. `owner` is the only role granted across all branches implicitly.

Roles: `staff`, `rider`, `manager`, `general_manager`, `owner`, `stock_manager`.

## Permission matrix

| Permission | staff | rider | manager | general_manager | owner | stock_manager |
|---|:--:|:--:|:--:|:--:|:--:|:--:|
| `orders.view` | ✓ | own only | ✓ | ✓ | ✓ | — |
| `orders.accept` | ✓ | — | ✓ | ✓ | ✓ | — |
| `orders.reject` | ✓ | — | ✓ | ✓ | ✓ | — |
| `orders.advance_status` | ✓ | own only | ✓ | ✓ | ✓ | — |
| `orders.assign_rider` | ✓ | — | ✓ | ✓ | ✓ | — |
| `orders.void` | — | — | ✓ | ✓ | ✓ | — |
| `orders.refund` | — | — | ✓ | ✓ | ✓ | — |
| `orders.refund_request` | ✓ | — | — | — | — | — |
| `orders.refund_request_own` | — | own only | — | — | — | — |
| `orders.discount` | — | — | ✓ | ✓ | ✓ | — |
| `orders.transfer_branch` | ✓ | — | ✓ | ✓ | ✓ | — |
| `orders.adjust_delivery_fee` | — | — | ✓ | ✓ | ✓ | — |
| `orders.create` | ✓ | — | ✓ | ✓ | ✓ | — |
| `menu.toggle_availability` | ✓ | — | ✓ | ✓ | ✓ | — |
| `menu.edit_content` | — | — | ✓ | ✓ | ✓ | — |
| `reports.view_operational` | ✓ | — | ✓ | ✓ | ✓ | — |
| `reports.view_financial` | — | — | ✓ | ✓ | ✓ | — |
| `promotions.manage` | — | — | ✓ | ✓ | ✓ | — |
| `customers.view` | — | — | ✓ | ✓ | ✓ | — |
| `customers.broadcast` | — | — | — | ✓ | ✓ | — |
| `reviews.moderate` | — | — | ✓ | ✓ | ✓ | — |
| `users.manage` | — | — | — | — | ✓ | — |
| `users.create_operational` | — | — | — | ✓ | — | — |
| `users.transfer_branch` | — | — | ✓ | ✓ | ✓ | — |
| `branches.manage` | — | — | — | — | ✓ | — |
| `business.manage` | — | — | — | — | ✓ | — |
| `content.manage` | — | — | — | ✓ | ✓ | — |
| `dashboard.performance` | — | — | ✓ | ✓ | ✓ | — |
| `settings.manage` | — | — | ✓ | ✓ | ✓ | — |
| `stock.manage` | — | — | — | — | ✓ | ✓ |
| `damage_reports.file` | ✓ | implicit | — | — | — | — |
| `damage_reports.review` | — | — | ✓ | ✓ | ✓ | — |
| `market_lists.record` | ✓ | — | ✓ | ✓ | ✓ | ✓ |
| `market_lists.approve` | — | — | ✓ | ✓ | ✓ | — |
| `delivery_fees.collect` | ✓ | — | ✓ | ✓ | ✓ | — |
| `freebies.approve` | — | — | ✓ | ✓ | ✓ | — |

`general_manager` holds the exact same permission set as `manager` (see `RolesAndPermissionsSeeder`'s
`$matrix` — the two lists are meant to be kept identical apart from `users.create_operational`),
plus two behavioural differences that aren't expressible as flat permissions:

- **Multi-branch performance oversight.** A `manager`'s `dashboard.performance` is scoped to
  whichever one branch is currently selected (`BranchContext::id()`), same as every other
  permission they hold. A `general_manager`'s is scoped to *every branch they hold
  `general_manager` at* (`BranchContext::branchIdsForRole($user, 'general_manager')`),
  aggregated simultaneously — see the `dashboard.performance` section below. Every other
  permission a `general_manager` holds (orders, menu, reports, promotions, customers, working
  hours) still only ever applies at whichever one branch is currently selected via the branch
  switcher, exactly like a plain `manager` — the multi-branch aggregate is specific to the
  Performance page, not a general "acts everywhere at once" capability.
- **`users.create_operational`** (`UserManagementController::create()`/`store()`) lets a
  `general_manager` create new `staff`/`rider` accounts — something a plain `manager` cannot do
  at all. Restricted server-side, not just by hiding options in the form: the role must be
  `staff` or `rider` (never `manager`, `general_manager`, or `owner`), and the branch must be
  one the actor holds `general_manager` at themselves. A `general_manager` gets no other
  `users.*` ability — no edit, no role removal, no delete, no branch transfer of a role they
  didn't just create (`users.transfer_branch` still covers moving an *existing* staff/rider,
  same as `manager`).

The money-touching permissions — `void`, `refund`, `discount`, `transfer_branch`,
`adjust_delivery_fee` — are deliberately separated so they can be audited independently. Never
fold them into a broader permission.

`orders.adjust_delivery_fee` (`DeliveryFeeAdjustmentService`, `OrderPolicy::adjustDeliveryFee`)
sits at the same tier as `void`/`refund`/`discount` — manager and above, unlike
`transfer_branch` which staff also holds. It sets or corrects the delivery fee for an address
whose customer never shared a location at checkout (see orders.md's "Delivery fee at arrival"
section); it directly changes what a rider is told to collect in cash, so it stays behind the
higher tier rather than staff's.

`orders.transfer_branch` (`OrderTransferService`, `OrderPolicy::transfer`) moves an order to a
different branch after placement. Unlike `void`/`refund`/`discount`, `staff` holds this one too
— transferring itself isn't money-touching in the way those are. But it can *trigger* a refund
(a delivery-fee decrease on an already-paid order), and that part never skips the approval
boundary: `OrderTransferService` checks `orders.refund` at the moment of transfer, same as
`RefundController::store()` does — manager/general_manager/owner get the one-click completed
refund, staff gets a pending request that still needs one of them to approve, exactly like
`orders.refund_request` everywhere else. Only reachable while the order is `paid` or `accepted`,
before any kitchen has started on it — see orders.md's "Branch transfer" section.

`reviews.moderate` (`ReviewManagementController`/`ReviewPolicy`) gates approving or rejecting a
customer-submitted review before it's shown publicly. Same audience and same branch-scoping
shape as `orders.refund`: a `manager` only moderates reviews at their own branch, a
`general_manager` at every branch they hold that role at, `owner` everywhere —
`ReviewPolicy::checkAtReviewBranch()` checks against the review's own `branch_id`, never the
ambient session branch, same as `RefundPolicy::checkAtRefundBranch()`. `staff` and `rider` hold
nothing here; moderating public-facing content is a business-reputation decision, not an
operational one.

`settings.manage` (`SettingsController`, `StaffMemberManagementController`) is held by
`owner`/`manager`/`general_manager` — business-wide configuration (the order reference
prefixes, `schema.md`'s Settings section, and the public "Meet our staff" roster shown on the
About page), not scoped to any branch. Unlike `branches.manage` and `users.manage` (still
owner-only), this one was deliberately opened up to `manager`/`general_manager` — the content
it gates isn't sensitive in the way branch/user management is.

`orders.refund` (`RefundController`/`RefundService`/`RefundPolicy` — see payments.md's Refunds
section for the full shape) is the one permission where `manager` and `general_manager` sit at
the *same* tier as `owner` rather than a tier below — all three can refund a customer directly
with no approval step, and can approve/deny a `staff` request. Branch-scoped like every other
order permission: a `manager` only holds it at their own branch, `general_manager` at every
branch they hold that role at. `orders.refund_request` (`staff` only — `rider` never touches
money) is the "may ask for a refund" ability: creates a `pending` request that needs an
`orders.refund` holder to approve before `staff` can complete it. `owner` shows `—` for
`orders.refund_request` in the matrix despite covering everything it allows and more:
`orders.refund`'s owner actions are gated through `Gate::authorize()`, which
`AppServiceProvider`'s `Gate::before` short-circuits for owner *before* the policy method — and
therefore before `RefundPolicy`'s own `$user->can()`/`canAny()` checks — ever runs. Owner
genuinely doesn't hold `orders.refund_request` in the seeder; they simply never reach the check
that would need it.

The Refunds sidebar page (`RefundController::index`, `RefundPolicy::viewAny` —
`orders.refund` *or* `orders.refund_request`) follows the exact same three-way branch split as
`dashboard.performance` below for `owner`/`general_manager`/`manager`: `owner` sees every
branch's refunds, `general_manager` sees every branch they hold that role at, `manager` sees
their one currently-selected branch. `staff` also reaches this page now (`orders.refund_request`
alone is enough for `viewAny`) — they get the same "one currently-selected branch" scope as
`manager` (`index()` never bypasses `BranchScope` for them either), but it's a review list, not
a queue they can act on freely: the Blade view wraps Approve/Deny in `@can('approve'|'deny',
$refund)`, which only `orders.refund` satisfies, so `staff` never sees those buttons at all —
only `Complete` on an already-`approved` request, same as everywhere else `orders.refund_request`
applies.

`damage_reports.review` (`DamageReportController`/`DamageReportService`/`DamageReportPolicy` —
schema.md's Damage reports section) is the same equal-tier shape as `orders.refund`:
`manager`/`general_manager`/`owner` all approve/deny as equals, branch-scoped the same way
(`manager` their one branch, `general_manager` every branch they hold that role at). Filing is
split differently than refunds, though: `staff` holds a real permission
(`damage_reports.file`, gating the "Report a damaged item" form on the Damage Reports page), but
`rider` holds none at all — a rider's ability to file is purely structural
(`DamageReportPolicy::create()`'s `$order->rider_id === $user->id` check, the same "own assigned
order only" shape as `orders.advance_status`), not a spatie permission, since every rider may
report on their own order and there's no sub-tier within the role that would need
differentiating. The matrix's "implicit" for `rider` reflects that — there's no
`damage_reports.file` row to hold, the ability comes from ownership of the order itself.

`users.transfer_branch` (moving a `staff`/`rider`/`manager` role assignment from one branch to
another — `UserManagementController::changeBranch()`, `UserPolicy::changeBranch()`) is a flat
permission plus relational rules that can't be expressed in the matrix alone:

- Nobody may transfer their own branch assignment, manager or owner included.
- A `manager`-role assignment can only be moved by an `owner` — a manager can transfer staff
  and riders, never another manager.
- A manager's authority is branch-scoped to the assignment's *current* branch, same pattern as
  `OrderPolicy::checkAtOrderBranch` — holding `manager` at Branch A does not let them transfer
  someone whose current assignment is at Branch B.
- `owner`-role assignments are never transferable through this action at all.
- **A rider still carrying a `ready`/`dispatched` order at the "from" branch can't be moved or
  have that role removed at all** — `UserManagementService::removeRole()` checks for one first
  and throws `UserManagementException` if found (`changeBranch()` is `removeRole()` +
  `assignRole()` under the hood, so this one check covers both a plain role removal and a
  transfer). `orders.rider_id` has no mechanism of its own to notice its rider no longer holds
  the role at that branch — without this guard the order would silently strand with a rider who
  can no longer act on it, `OrderPolicy::advanceStatus`/`arrive` denying every action on it from
  then on with nothing more informative than a bare "This action is unauthorized" the next time
  they try. Reassign the order or let them complete it first.

`dashboard.performance` (`PerformanceController`) is the business-overview page `owner`,
`general_manager` and `manager` all land on at `/dashboard` — but none of the three see the
same data. `owner` gets it cross-branch, aggregated across every branch, same as it's always
been (`$ignoreBranchScope = true` — unconditional, so a brand new branch shows up for owner
without needing any role row at all). `general_manager` gets it aggregated across only the
branches they hold `general_manager` at (`$scopeBranchIds`, an explicit list — never "all
branches", which would silently grow to include a branch they don't actually oversee the
moment it's created). `manager` gets their one currently-selected branch only. This is decided
by actual role (`BranchContext::hasRoleAtAnyBranch()`), never by which branch happens to be
selected — a manager who somehow had the cross-branch view would be reading other branches'
revenue. The "By branch" breakdown table is `owner`/`general_manager` only (`$crossBranch`):
there is nothing to compare when a manager can only ever see their own one branch.

On the Operations tab, `owner` and `general_manager` can additionally drill into a single
branch via the `branch` query param — `PerformanceController` only honours it when
`$crossBranch` is true, and for `general_manager` specifically only when the submitted branch
is one of their own (`$scopeBranchIds`); otherwise it's silently dropped back to the aggregate,
never trusted, so neither a plain manager nor a general_manager tampering the query string can
peek at a branch they have no role at. The drilldown and the "By branch" table both call
`OrderReportService::operationalSummary()` / `financialSummary()` per branch with an explicit
`$branchId`, never by mutating session state — same reasoning as
`PerformanceReportService::itemSales()`'s own `$branchId` param. The aggregate views
(`salesSummary()`, `itemSales()`, `operationalSummary()`) take an equivalent `$branchIds` list
for `general_manager`'s multi-branch case, alongside the existing `$ignoreBranchScope` (owner,
unconditional) and single `$branchId` (manager) — `$branchIds` wins over `$branchId` whenever
both could apply.

`UserPolicy::changeBranch()` blocks `owner`, `manager` **and** `general_manager` role rows from
being transferred through `UserManagementController::changeBranch()` by anyone but `owner` (who
bypasses the policy entirely via `Gate::before`) — a `general_manager` outranks a plain
`manager`, so a `manager` actor moving one of their assignments is exactly as wrong as moving
another `manager`'s.

`dashboard.working-hours.*` (`WorkingHoursController`) is its own sidebar item — the weekly
opening schedule, not part of Reports and invoices. Deliberately reuses `reports.view_financial`
rather than a dedicated permission: that permission is already exactly owner+manager (see the
matrix above), which is the audience asked for, so a new permission would only duplicate it. Its
routes are kept out of the `dashboard.reports.*` name prefix on purpose — the "Reports and
invoices" sidebar link's `:active` check is the wildcard `routeIs('dashboard.reports.*')`, and
sharing that prefix would make it light up as active on this page too. Same owner/manager split
as `dashboard.performance`: owner picks any branch via a `branch` selector
(`BranchContext::selectableBranchesFor()`), manager is pinned to `BranchContext::id()`. The
controller ignores a submitted `branch` value for anyone who isn't owner, so a manager can
never write another branch's schedule by tampering with the form field.

## Enforcement

**Branch scoping is enforced by a global scope on the model, not by `where` clauses in
queries.** Apply it to `Order`, and to every other branch-owned model.

One forgotten filter in one report leaks another branch's revenue. Model-level scoping means
you cannot forget.

Riders get a further restriction: they only ever see orders where `rider_id = auth()->id()`.
There is no claimable pool — see orders.md's rider assignment section. `Rider\DashboardController
::data()` deliberately bypasses `BranchScope` rather than relying on it — `rider_id = auth()->id()`
is already a stricter, sufficient filter on its own, and a rider can now hold the role at more
than one branch (see below), so an order they're genuinely carrying must never disappear just
because their ambient session branch has since changed.

**A single `Order` can be acted on by someone whose ambient session branch isn't that order's
branch** — a rider or `general_manager` holding their role at more than one branch is the
routine case, not an edge case. Two call sites this affects, both already fixed to the same
pattern:

- **`Order $order` route-model binding** (`orders.accept`/`reject`/`advance`/`cancel`/
  `assign-rider`/`confirm-momo-payment`/`transfer-branch`/`delivery-fee`/`arrive`, and
  `dashboard.orders.show`) — `Order::resolveRouteBinding()` deliberately bypasses `BranchScope`,
  because every one of these routes re-checks the order's own `branch_id` through `OrderPolicy`
  (or, for `arrive`, its own `rider_id` check) immediately after. The policy is the actual
  authorization; the ambient session branch was never meant to gate reaching it at all.
- **A service's own "lock the row for the transaction" re-fetch** — `OrderStateMachine::
  transition()`, `OrderTransferService::transfer()`, `DeliveryFeeAdjustmentService::adjust()`,
  `OrderArrivalService::arrive()`, and `RefundService::complete()` (the original example of this
  pattern) all build a *fresh* `Order::whereKey(...)->lockForUpdate()` query inside their own
  transaction, for concurrency safety against a *different* concurrent request — not as a second
  permission check. That fresh query re-registers `BranchScope` unless explicitly bypassed
  (`Order::withoutGlobalScope(BranchScope::class)->whereKey(...)`), which would silently 404 the
  very order the caller already resolved and was already authorized against, the moment the
  actor's session branch differs from it. `$order->fresh()`/`->refresh()` are unaffected — both
  already use `newQueryWithoutScopes()` internally — this only bites a hand-written `Model::
  whereKey()`/`::where()` query.

Getting either of these wrong doesn't look like a security hole (the policy still runs — or
would, if binding even succeeded) — it looks like a plain crash: "No query results for model
[Order]" surfacing as a bare 404 for a legitimate, correctly-permissioned actor.

## Stock management

`stock.manage` (create/edit stock items, set quantities and low-stock thresholds, and view a
branch's movement history) is `owner`-only in the base matrix, plus the dedicated
`stock_manager` role — the only permission stock has at all now. Staff/manager/general_manager
no longer hold any stock permission: stock moves entirely off recipe-driven automatic deduction
(schema.md's "Recipes and stock deduction" section) rather than a day-to-day manual "record a
sale" action, which was removed once that existed. `rider` never held any stock permission
either way — they never touch ingredient stock.

**Pharmacies and shops (owner, 2026-11-27):** managers and general managers also manage stock at
the branch they're on (`Gate::before` in AppServiceProvider, `stock.manage` only, never at a
restaurant), so they can receive deliveries, count and transfer.

`stock_manager` exists because this app has **no mechanism to grant a permission to one
specific user outside a role** (`givePermissionTo()` is never called anywhere except this
seeder) — "owner can assign anyone to manage stock" therefore has to be a role, not a per-user
override. It's listed in `UserManagementController::ROLES` and `CreateUserRequest`, so it's
assignable/creatable through the exact same roster UI as every other role, branch-scoped the
same way — assigning it at one branch only grants stock rights at that branch, never every
branch, same as `manager`.

`StockItem` carries its own `branch_id` and the standard `BranchScope`, same as every other
branch-owned model. `StockMovement` (the append-only ledger backing every restock/sale,
mirroring `order_events`) carries no `branch_id` of its own — it's reached only through its
`StockItem`.

## Guards

- `web` guard — `users` table (staff, managers, general_manager, owner)
- `rider` guard — same `users` table/provider as `web`, but its own guard (`config/auth.php`).
  Riders are still not a separate identity store — the identity model is unchanged, just the
  guard. This exists purely so a staff login and a rider login can be simultaneously active in
  the same browser: Laravel's `SessionGuard` namespaces its session key by guard name, so `web`
  and `rider` each get their own slot in the same session instead of one overwriting the
  other's — logging in on `/rider/login` no longer silently logs out whoever was on `/login` in
  another tab, and vice versa. A handful of routes are reachable by either guard
  (`auth:web,rider` — `routes/auth.php`'s email verification/password confirm/force-password-
  change, `/branches/select`, and `orders.advance`/`orders.arrive` — the only two order actions
  a rider takes themselves, per the `orders.advance_status`/`arrive` rows above; every other
  `dashboard/orders/{order}/*` action stays `web`-only), and `routes/channels.php`'s two channels declare
  `['guards' => ['web', 'rider']]` so `/broadcasting/auth` (a separate request from whichever
  page opened the Echo connection) checks both. `Auth::guard('web')->logout()`/
  `Auth::guard('rider')->logout()` only clear that one guard's own session key — never call
  `session()->invalidate()` on logout (staff, rider, or customer): it flushes the *entire*
  session, which would silently log out whichever other guard is coexisting in the same
  browser. `session()->regenerate()` still rotates the session ID and CSRF token — the part
  that actually matters for logout hygiene — without touching another guard's data.
- `customer` guard — `customers` table
- `sanctum` — API tokens for the future mobile app

**Never authenticate a customer against the `users` table or vice versa.** Any permission
check reached by a customer-guard request is a bug.

## Pages per user (owner, 2026-11-28)

`App\Services\Users\PageAccessService`. Owners and managers tick which sidebar pages each person has
(Users → a person → Pages). The role still decides; `user_page_access` records only a difference, so a
user nobody has ticked works exactly as their role says. The same at every branch.

- **The pages** (`PageAccessService::PAGES`): Order History, Rider cash-up, Item availability, Menu
  Editor, Hero Slider, Promotions, Customers, Reviews, Reports and invoices, Refunds, Damage Reports,
  Freebies, Market list, Working Hours, Customer credit, Warranty look-up, Claims, Stock — each with its
  route-name patterns, the permissions that mean "the role gives it", and those a tick grants. Never
  ticked: Dashboard, Help, Switch branch (everyone's), Users, Branches and the Settings pages (owner
  and managers').
- **Taken away**: gone from the sidebar (`@haspage`, not `@page`, which is CSS's print rule) and its
  addresses answer 403 (`EnsurePageAllowed`, web group).
- **Added**: in the sidebar, and its grant permissions are the person's **on that page's own
  addresses only** (`Gate::before` in `AppServiceProvider`). Adding Promotions to a cashier opens
  Promotions; `can('promotions.manage')` stays false everywhere else, and pages sharing a permission
  (Refunds, Customer credit and Claims all use `orders.refund`) aren't opened with it.
- **Who ticks** (`canTick()`): the owner, anyone but an owner or a rider; a manager or general manager,
  the staff of a branch they manage. Never yourself, and never a page you don't have yourself.
- **New staff** (`UserManagementService::create()`, role staff) start with Dashboard, Order History,
  Refunds, Help, Item availability, Reports and invoices and Rider cash-up (`NEW_STAFF_PAGES`); any
  other page their role gives (Market list, Damage Reports, Warranty look-up) starts taken away.

## Adding permissions

New permissions go in a seeder, not a migration, so they can be re-run. Update the matrix
above in the same commit — a permission that exists in code but not in this table will drift.

## Report branch filter

Every Reports and invoices tab shares `ReportBranchFilter`: owner picks any branch or all;
`general_manager` and `manager` pick only branches they hold that role at, or all of their own;
staff get no filter and stay pinned by BranchScope. A branch outside someone's set is dropped,
never trusted, on pages and downloads alike. With no choice made, tabs show that person's whole
set, except Sales, which stays on the current branch because it's built around that branch's
open shift (`branch=all` is its explicit overall view).

## Account suspension

`AccountSuspensionService` (owner decision 2026-11-10) — `users` and `customers` both carry
`suspended_at`/`suspended_by`/`suspension_reason`. Owner may suspend anyone except another owner;
a general_manager only staff/riders whose every role is at a branch they hold general_manager at,
plus any customer; nobody suspends themselves, and nobody can suspend an owner. Not a role
permission — the rule lives in the service, which the controllers just call. A suspended account is
refused at all three logins, signed out on its next request (`EnsureAccountNotSuspended`, web
middleware group), loses its Sanctum tokens and stored sessions, is skipped by
`BranchContext::usersWithRole()` (escalation/stock SMS, push) and rider auto-assignment, and — for
a customer — can't place `web`-channel orders or re-register by phone (the POS still can).


## Market list

`market_lists.record` — record a purchase/expense list (staff, manager, general_manager, owner,
stock_manager). `market_lists.approve` — approve or send back (manager, general_manager, owner),
checked against the list's own branch like damage reports. On top of the permission,
`MarketListService::approverTierAllows()` (owner, 2026-11-11): nobody approves their own list,
and a list recorded by a `manager` or `general_manager` (`market_lists.recorder_role`) can only be
approved by the owner. The owner's own lists are approved automatically. Viewing follows the
Refunds/Damage Reports three-way scope: owner every branch, general_manager their GM branches,
everyone else the current branch — and a recorder without `market_lists.approve` sees only
their own lists.

Deleting a list that isn't approved yet (pending or sent back — owner, 2026-11-12) is
`MarketListPolicy::delete()`: the recorder may withdraw their own, otherwise the same people who
could approve it (same tier rule). It's a hard delete — items, history and receipt photo gone,
only a `Market list deleted` log line left (`MarketListService::delete()`). Approved lists can
never be deleted; the service refuses even the owner, whom `Gate::before` lets past the policy.

## Rider cash-ups

`delivery_fees.collect` (owner, general_manager, manager, and staff since 2026-11-20) — take a
rider's cash-up (food money, plus fees when handed in) at this device's open till, or void one
(`RiderCashupService`, the "Rider cash-up" menu item). Kept apart from the other money
permissions so it can be audited on its own. Checked against the cash-up's own branch; staff and
managers only at their current branch, a GM at their GM branches, owner everywhere. Who gets the
delivery fee (`delivery_fee_handling`) is the owner's choice only (`business.manage`, Settings →
General).

## Freebies

Any POS user (`orders.create`) can place a freebie (payment method `complimentary`).
`freebies.approve` (manager, general_manager, owner) approves or rejects it afterwards, checked
at the order's own branch, with the market list's tier rule (`FreebieService::approverTierAllows()`,
owner 2026-11-14): nobody approves their own, a manager's or GM's freebie needs the owner, and the
owner's own are approved automatically. Kept apart from the other money permissions so it can be
audited on its own.

## Business profile

`business.manage` (owner only, owner decision 2026-11-15) — the Business profile page
(`BusinessProfileController`): the business's name, wording, contact details, social links, logo,
icon, brand colours and main branch (`BusinessProfile`). A manager or GM can't rename the business
or swap its logo; the ordinary Settings page (`settings.manage`) stays theirs.

The Modules page (Settings → Modules, `ModuleController`) also uses `business.manage`: only the
owner switches modules on or off (owner decision 2026-11-15).

**Counter sign-in (Express POS step 7b, owner 2026-11-15).** Till staff (`BranchContext::
runsATill()`) can sign in with Staff ID + PIN (`PinService`, `AuthenticatedSessionController::
storePin`), but only on a device set up as a counter, and only at that counter's branch where
they hold the staff role. Managers, GMs and the owner always use email + password, even if a PIN
were somehow set. Five wrong tries lock that Staff ID on that IP for 15 minutes
(`PinLoginRequest`). Anyone who can open a user's edit page (users.manage, manager, GM) can set or
remove a till staff member's PIN; Counters themselves are `settings.manage`.

`content.manage` (owner and general manager, owner decision 2026-11-15) — Settings → Website
content: page text, search titles and descriptions, the FAQ and the About page (schema.md's
"Website content"). Page text changes more often than the business's identity, so a GM can do
it; a regular manager can't.
