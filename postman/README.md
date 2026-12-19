# Postman API tests

The collection exercises the public PHP pages, inventory item/size APIs, the online reservation API, and staff order processing.

## Import and configure

1. In Postman, import `garments.postman_collection.json` and `garments.local.postman_environment.json`.
2. Select **Garment Shop - local**. Set `base_url` to the app's origin and install path, without a trailing slash (for example `http://localhost/garments`).
3. Set `staff_username` and `staff_password` to a **manager or administrator** account. Catalog create/edit/archive operations require that role. Keep credentials in Postman's local/current environment values; do not export or commit real credentials.
4. Ensure Apache/PHP and MySQL are running, the database has the inventory/order migrations installed, and online reservations are open.
5. Use a disposable local/test database. The test sequence creates an item, a size with opening stock, a reservation, and audit/history records. It then cancels the reservation, deactivates the size, and archives the item. These records are deliberately retained by the app's business rules.

## Run the full sequence

Clear Postman's cookies for the app host, then run the collection in order:

1. **Public pages** — checks the home page, catalog, filters, and tracking form.
2. **Authentication gate** — verifies the staff stock endpoint rejects a guest with HTTP 401.
3. **Staff-only JSON API** — the **Sign in (runs first)** folder fetches the login form's CSRF token and signs in. Postman runs subfolders before loose requests, so keep sign-in in its own first subfolder.
4. **Catalog CRUD** — discovers a category, creates and reads a temporary item and size, updates both, and checks live stock.
5. **Reservation and order lifecycle** — creates a real online reservation through the app's atomic reservation flow, reads it, approves it, then cancels it through the audited status transition.
6. **Safe cleanup and HTTP method checks** — deactivates the size, archives the item, checks HEAD and OPTIONS, and confirms that replacing an order with PUT is rejected with HTTP 405.

The collection uses CSRF headers and the Postman cookie jar for session continuity. It does not permanently delete items, sizes, or orders: items are archived, sizes deactivated, and orders cancelled so inventory and audit history remain intact. Each full run creates a new order/history record; rerun against test data only.

## Supported methods

| Resource | Methods | Behavior |
|---|---|---|
| `admin/api/inventory.php?resource=items` | GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS | Item create/read/update; DELETE archives. |
| `admin/api/inventory.php?resource=variants` | GET, POST, PUT, PATCH, DELETE, HEAD, OPTIONS | Size create/read/update; DELETE deactivates. Opening stock is recorded as a normal inventory movement. |
| `api/orders.php` | GET, POST, HEAD, OPTIONS | GET returns a session CSRF token; POST creates a reservation through existing validation and stock rules. |
| `admin/api/orders.php` | GET, PATCH, DELETE, HEAD, OPTIONS | Staff reads orders and uses valid status transitions; DELETE cancels and releases held stock. PUT is intentionally unsupported. |

Stock lookup remains available at `admin/walkin_api.php?do=stock&ids=<variant_id>` and requires a staff session.

## Edge cases collection

`garments.edge-cases.postman_collection.json` covers role checks, error responses, a full order lifecycle (reserve, slip, payment, claim) and regression checks. Run it in order against a test database.

- Besides `staff_username` and `staff_password` (manager or administrator), set `counter_username` and `counter_password` to an account with the **staff** role.
- Folder 1 changes nothing, so it can be run on its own against any copy of the app.
- Folder 5 checks bugs fixed on 2026-12-17: huge page numbers, reactivating a size, text values for `is_active`, and the hourly order limit.
- The API refuses further reservations with HTTP 429 after `public_orders_per_ip_hour` orders (default 10) from one device. Folder 5 uses up that allowance, so wait an hour before running either collection again, or use a fresh test database.

## Sending your own requests

`garments.send-requests.postman_collection.json` signs in by itself before every request, using `staff_username` and `staff_password` from the selected environment. Open a request, edit the Body and press Send. The requests change the real data of the site in `base_url`.
