# Aapnastore — Commission-Based Multi-Vendor Marketplace SaaS

> **Important Isolation Rule:** `Aapnastore` is a completely separate project from `galamaal-online`. Never deploy `Aapnastore` changes to `galamaal.online` or modify `galamaal.online`'s database/hosting folder.

## 1. Product Purpose & Architecture
Unlike Galamaal.online (where each merchant gets an isolated storefront website and PWA), **Aapnastore** is a **single unified marketplace** (Swiggy / Blinkit model) with a **commission-based revenue model** (`₹0` setup fee, `₹0` yearly subscription):

- **Single Unified Customer Storefront (`index.php` + Mobile Apps)**:
  - Customers browse all active stores in one place (`/?store_id=<id>`), search stores/products, and place single-store orders.
  - Designed to serve **Web + Android + iOS** customer and rider apps via `/api/v1/`.
- **Vendor Admin Panel (`/admin/`)**:
  - When SuperAdmin onboards a store, the system provisions a **Vendor Admin Panel** and **Rider Panel**—**no** standalone per-store website or PWA.
  - Vendors manage products, groups, orders, riders, and track commission dues in `/admin/commission.php`.
- **Rider Panel & App (`/agent/` & `/api/v1/rider.php`)**:
  - Delivery partners manage assigned orders, update status (`out_for_delivery` → `delivered`), and send live GPS coordinates.
- **SuperAdmin Master Console (`/superadmin/`)**:
  - Onboard vendors (`/superadmin/provision.php`) with configurable `commission_percent` (default `10%`) and `commission_limit` (default `₹5,000`).
  - Monitor platform GMV, total commission earned, pending vendor dues, and record settlements (`settle_commission`).

## 2. Commission Flow
1. **Order Placement** ([place_order.php](place_order.php) & [api/v1/place_order.php](api/v1/place_order.php)):
   - Computes and stores `commission_percent`, `commission_amount`, and `vendor_payout` on the `orders` row (`commission_status = 'pending'`).
2. **Order Delivered** ([includes/commission.php](includes/commission.php) via `admin/order_action.php`, `agent/order_action.php`, `api/v1/rider.php`):
   - Calls `record_order_commission($pdo, $orderId)` (idempotent) to insert a `debit` entry into `commission_ledger` and increment `tenants.commission_balance`.
3. **Order Cancelled**:
   - Calls `waive_order_commission($pdo, $orderId)` to reverse any pending commission debit and mark `commission_status = 'waived'`.
4. **Settlement** (`/superadmin/index.php`):
   - Calls `settle_vendor_commission($pdo, $tenantId, $amount, $note)` to record a `settlement` credit and reduce `tenants.commission_balance`.

## 3. Key Files & APIs
- **Config & DB**: `config.php` (`DB_FILE = data/aapnastore.sqlite`, `PLATFORM_COMMISSION_PERCENT = 10`), `includes/db.php` (`PRAGMA user_version = 2`), `includes/commission.php`
- **Unified Storefront**: `index.php`
- **Mobile & Web REST APIs (`/api/v1/`)**:
  - `GET /api/v1/stores.php` — List/filter active stores
  - `GET /api/v1/store_catalog.php?store_id=...` — Store catalog, categories, delivery areas
  - `POST /api/v1/place_order.php` — Single-store checkout with commission calculation
  - `GET /api/v1/orders.php?phone=...` or `?order_code=...` — Global customer order history & tracking
  - `POST/GET /api/v1/rider.php?action=login|orders|update_status|location` — Token-auth Rider API

## 4. Running Locally
```powershell
php -S localhost:8090 -t c:\Users\sonow\.gemini\antigravity-ide\scratch\Aapnastore
```
- Storefront: `http://localhost:8090/`
- SuperAdmin: `http://localhost:8090/superadmin/` (`master` / `master#2026`)
