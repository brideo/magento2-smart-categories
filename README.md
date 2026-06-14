# Brideo_SmartCategories

Shopify-style **smart collections** for Mage-OS / Magento 2. Any category can be
flagged as *smart*; its product membership is then derived automatically from an
attribute rule tree (e.g. *price > 100 AND color = Blue*) instead of being curated
by hand.

Matched products are materialised into the standard `catalog_category_product`
table, so storefront category pages, layered navigation, search and indexers all
work unchanged. Recompute is **never done on the fly** — it runs on save (enqueued
to a message queue) and on a cron safety-net.

## Features

- **Rules on the category page** — a collapsible *Smart Rules* fieldset is added to
  the existing category edit form, reusing Magento's native condition-tree widget.
- **Pure rule-managed membership** (Shopify semantics) — recompute fully reconciles
  the category's products; manual assignments on a smart category are replaced.
- **Asynchronous, never inline** — product/category saves enqueue work onto a
  MySQL-backed message queue; a consumer (run by cron) processes it.
- **Cron safety-net** — a nightly full reconciliation catches changes that bypass
  save events (bulk imports, mass actions, direct DB edits).
- **CLI** — manual recompute on demand.

## Requirements

- Mage-OS 2.2.2 / Magento 2 (PHP 8.x)
- `Magento_PageBuilder` (declared in `module.xml` sequence) — its condition-builder
  block/JS is reused to host the rule widget inside the UI-component category form.
- `Magento_CatalogWidget`, `Magento_Rule`, `Magento_MessageQueue` (core).

## Installation

```bash
bin/magento module:enable Brideo_SmartCategories
bin/magento setup:upgrade
bin/magento setup:di:compile        # production / when DI changes
bin/magento cache:flush
```

This adds two category attributes:

| Attribute          | Type | Purpose                                              |
|--------------------|------|------------------------------------------------------|
| `smart_is_enabled` | int  | Marks the category as rule-driven.                   |
| `smart_conditions` | text | Serialized condition tree (JSON, hidden from the UI).|

## Usage

1. **Admin → Catalog → Categories** → pick a category → open **Smart Rules**.
2. Toggle **Enable smart rules** and build the conditions (same widget as Catalog
   Price Rules / the Products List widget).
3. **Save**. A recompute is enqueued automatically.
4. Ensure consumers run (cron, or manually):

   ```bash
   bin/magento queue:consumers:start brideo_smartcategories.category_recompute --max-messages=100
   bin/magento queue:consumers:start brideo_smartcategories.product_evaluate   --max-messages=100
   ```

### CLI

```bash
# Recompute every enabled smart category
bin/magento brideo:smart-categories:recompute

# Recompute a single category
bin/magento brideo:smart-categories:recompute --category-id=42
```

## Configuration

**Stores → Configuration → Brideo → Smart Categories**

| Setting                  | Path                                           | Default     |
|--------------------------|------------------------------------------------|-------------|
| Enable Recompute         | `brideo_smartcategories/general/enabled`       | `1`         |
| Reconcile Batch Size     | `brideo_smartcategories/general/batch_size`    | `500`       |
| Cron Schedule            | `brideo_smartcategories/cron/schedule`         | `0 3 * * *` |

When *Enable Recompute* is off, save triggers, the queue handler and the cron all
no-op.

## How it works

```
Category save ─┐                                   ┌─ ConditionsMatcher ────────┐
Product save  ─┤─ Observer ─▶ Publisher ─▶ [MySQL ─┤  (CatalogWidget rule +     ├─▶ MembershipSynchronizer
               │              (enqueue)    queue]  └─  Sql\Builder → product IDs)┘   (reconcile catalog_
Cron (nightly)─┴────────────────────────────────────────────────────────────────────  category_product)
```

- **Conditions storage** — the posted rule tree is serialized into the
  `smart_conditions` attribute on the `catalog_category_prepare_save` event
  (`Observer/SerializeConditionsObserver`). The widget renders/round-trips it via
  the reused PageBuilder block + `pagebuilder/form/element_productconditions[_child]`
  controllers.
- **Matching** (`Model/ConditionsMatcher`) — hydrates a `Magento\CatalogWidget\Model\Rule`
  from the stored conditions and attaches them to a product collection as SQL
  filters via `Magento\Rule\Model\Condition\Sql\Builder` — the same path the
  "Products List" widget uses. An empty/attributeless tree matches **nothing**
  (guard against accidentally assigning the whole catalogue).
- **Materialisation** (`Model/MembershipSynchronizer`) — diffs matched vs current
  product IDs and writes `catalog_category_product` directly (avoids re-firing
  category-save events), then reindexes only the affected products
  (`catalog_category_product`, `catalog_product_category`).
- **Triggers** — `Observer/CategorySaveObserver` and `Observer/ProductSaveObserver`
  publish to topics `brideo_smartcategories.category_recompute` /
  `brideo_smartcategories.product_evaluate`. Handled by `Model/Queue/RecomputeHandler`.
  The core `consumers_runner` cron drains them automatically.

## Structure

```
Brideo/SmartCategories/
├── Console/Command/RecomputeCommand.php       # bin/magento brideo:smart-categories:recompute
├── Cron/FullReconcile.php                     # nightly safety-net
├── Model/
│   ├── ConditionsMatcher.php                  # conditions → matching product IDs
│   ├── MembershipSynchronizer.php             # reconcile category ↔ product
│   ├── SmartCategoryProvider.php              # enabled smart categories
│   ├── Config.php                             # store-config accessors
│   ├── ResourceModel/CategoryProductLink.php  # direct pivot-table writes
│   └── Queue/{Publisher,RecomputeHandler}.php # enqueue + consume
├── Observer/                                  # serialize conditions + save triggers
├── Setup/Patch/Data/AddSmartCategoryAttributes.php
├── Test/Unit/Model/ConditionsMatcherTest.php
├── etc/                                       # module, di, events, queue_*, crontab, acl, config, system
└── view/adminhtml/ui_component/category_form.xml   # Smart Rules fieldset
```

## Testing

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/Brideo/SmartCategories/Test/Unit
vendor/bin/phpcs --standard=Magento2 app/code/Brideo/SmartCategories/
```

## Notes & limitations

- Requires `Magento_PageBuilder` for the admin condition widget.
- Conditions are evaluated against **default-store** attribute values.
- Membership is **fully rule-driven** — manual product assignments on a smart
  category are removed on recompute (intended Shopify behaviour).
