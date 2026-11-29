# Clothes Online Ordering and Management System

A PHP 8+ and MySQL clothing store with GCash QR, Cash on Delivery, and PayMongo Hosted Checkout.

## Project structure

```text
clothes-online-ordering/
├── .gitignore
├── .htaccess
├── index.php
├── README.md
├── schema.sql
├── config/
│   ├── .htaccess
│   ├── app.php
│   ├── database.php
│   ├── local.example.php
│   └── paymongo.php (Hosted Checkout client and webhook verification)
├── migrations/
│   ├── .htaccess
│   ├── 20261125_gcash_cod.sql
│   ├── 20261128_customer_accounts.sql
│   └── 20261128_everyday_plain_t_shirt.sql
├── includes/
│   ├── .htaccess
│   ├── auth.php
│   ├── customer-auth.php
│   ├── csrf.php
│   ├── footer.php
│   ├── functions.php
│   └── header.php
├── admin/
│   ├── dashboard.php
│   ├── login.php
│   ├── logout.php
│   ├── includes/
│   │   ├── .htaccess
│   │   ├── footer.php
│   │   └── header.php
│   ├── categories/
│   │   ├── _form.php
│   │   ├── create.php
│   │   ├── delete.php
│   │   ├── edit.php
│   │   └── index.php
│   ├── orders/
│   │   ├── confirm-payment.php
│   │   ├── helpers.php
│   │   ├── index.php
│   │   ├── update-status.php
│   │   └── view.php
│   └── products/
│       ├── _form.php
│       ├── create.php
│       ├── delete.php
│       ├── edit.php
│       ├── helpers.php
│       └── index.php
├── public/
│   ├── cart.php
│   ├── checkout.php
│   ├── customer-login.php
│   ├── index.php
│   ├── payment-success.php
│   ├── payment-cancel.php
│   ├── paymongo-webhook.php (signed payment confirmation)
│   ├── track-order.php
│   ├── my-purchases.php (legacy URL redirects to the shop)
│   ├── product.php
│   ├── register.php
│   └── assets/
│       ├── css/app.css
│       └── images/
│           ├── placeholder.svg
│           └── gcash-qr.jpg (store's GCash QR image)
└── uploads/
    └── products/
        ├── .gitkeep
        └── .htaccess
```

`product_variants` stores stock per size. The cart is kept in the PHP session. Order item names, sizes, and prices are snapshots so order history remains useful if a product changes or is deleted.

## Requirements

- PHP 8.0 or newer with PDO MySQL, cURL, sessions, and file uploads enabled.
- MySQL 5.7+ or MariaDB with InnoDB support.
- Apache is recommended for the included `.htaccess` protections.
- The store's GCash QR image for GCash checkout; Cash on Delivery works without it.

## Local setup (XAMPP)

1. Copy the project into XAMPP's `htdocs` directory and name the folder `clothes-online-ordering`, for example `C:\xampp\htdocs\clothes-online-ordering`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open phpMyAdmin and import `schema.sql`. It creates the `clothes_online_ordering` database, tables, categories, 15 products, size stock, and an administrator. For an existing database, run the applicable migrations once: `migrations/20261125_gcash_cod.sql` for the payment reference field, `migrations/20261128_everyday_plain_t_shirt.sql` for the seeded product rename, and `migrations/20261128_customer_accounts.sql` for customer accounts and order linking.
4. Copy `config\local.example.php` to `config\local.php`. Edit the copied file:
   - Set `APP_BASE_URL` to `http://localhost/clothes-online-ordering`.
   - Set `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASSWORD` for your MySQL account. The XAMPP defaults in the example are `127.0.0.1`, `3306`, `clothes_online_ordering`, `root`, and an empty password.
5. Make sure `uploads\products` is writable by the PHP/Apache process.
6. Visit `http://localhost/clothes-online-ordering/public/index.php`.
7. Visit `http://localhost/clothes-online-ordering/admin/login.php` for the administrator area.
8. The store's GCash QR image is included at `public\assets\images\gcash-qr.jpg`.

Initial administrator setup:

- `schema.sql` creates an administrator placeholder with no usable password.
- Generate a password hash locally with `php -r "echo password_hash('YOUR_NEW_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"`.
- Replace the placeholder `password_hash` in `schema.sql` or update `admins.password_hash` for `admin@example.com` in the database before deployment.

## Checkout and payment

- **GCash QR:** The customer scans the store's QR code, pays in GCash, and enters the receipt transaction reference. The order stays unpaid until an administrator checks the GCash account and confirms the transfer in the order details.
- **Cash on Delivery:** The customer pays the courier on delivery. Staff can prepare and ship a COD order while payment is pending, then record payment after cash is collected.
- **PayMongo Hosted Checkout:** Customers can pay by card, GCash, or QR Ph on PayMongo's secure checkout page. The storefront creates a pending order, reserves its stock, and redirects to PayMongo. Only the signed `checkout_session.payment.paid` webhook marks the order paid; the browser success redirect is not proof of payment.
- A customer-entered GCash reference is not proof of payment. Never mark an order paid before verifying the transfer in GCash.
- New orders reserve their selected stock when submitted. Canceling an unpaid GCash, COD, or PayMongo order returns that reserved quantity to inventory. A PayMongo payment arriving after cancellation is recorded for manual review; the order stays cancelled.
- PayMongo checkout is disabled until both the API key and webhook secret are configured.
- Customers can track order status with their order number. Shipped orders show an explicitly labeled illustrative courier animation; it is not connected to a courier or GPS and does not show real streets or distance. The delivery map opens only on request; opening it shares the saved delivery address with Google Maps.
- Customers must create an account or sign in before browsing products, using the cart and checkout, or tracking orders. Signed-out visitors see no shop navigation. Orders are associated with the signed-in customer account. The My Purchases page has been removed from the storefront.

## Shared hosting deployment

1. Confirm the host provides PHP 8+, MySQL/MariaDB, PDO MySQL, cURL, HTTPS, and writable uploads.
2. Upload the project into the site's document root and configure `config/local.php` with production database credentials and `APP_BASE_URL=https://your-domain.example`. Use unique, strong passwords.
3. Import `schema.sql` into the hosting database. If the host does not allow `CREATE DATABASE`, remove the initial `CREATE DATABASE` and `USE` statements and import into the database created in the hosting control panel.
4. Keep `config/local.php` out of version control and verify that the host honors the included `.htaccess` files. They disable directory listings and deny web access to configuration, shared includes, and the SQL file. If `.htaccess` is unsupported, move private configuration outside the document root and deny direct access to private source files in the host's Apache configuration before deployment.
5. Include the store's QR image at `public/assets/images/gcash-qr.jpg`, and verify that the admin can confirm payments.
6. Change the seeded administrator password and test the storefront, admin, image upload, GCash verification, and COD flow before sharing the site.

The project root is the web root: `index.php` loads the storefront from `/public`, and management remains under `/admin`. Set `APP_BASE_URL` to the domain root (for example, `https://your-domain.example`), and ensure the host honors the included access rules.

### PayMongo setup

1. In `config/local.php` or the server environment, set `PAYMONGO_SECRET_KEY` and `PAYMONGO_WEBHOOK_SECRET`. Use credentials from the same PayMongo mode: `sk_test_...` with a test-mode webhook secret during testing, or `sk_live_...` with the live-mode webhook secret after launch. Do not commit these values or share them in chat.
2. In the PayMongo dashboard for that same mode, add a webhook pointing to `https://your-domain.example/<project-path>/public/paymongo-webhook.php` and subscribe to `checkout_session.payment.paid`. Copy the webhook signing secret into `PAYMONGO_WEBHOOK_SECRET`.
3. Use a public HTTPS deployment for end-to-end testing. A local XAMPP URL cannot receive PayMongo's webhook, so a browser redirect alone will leave the order pending. Test with PayMongo test credentials and a reachable HTTPS webhook before switching to live credentials.
4. Confirm a completed test payment becomes Paid only after the signed webhook arrives. If payment is received after staff cancel an order, the order remains cancelled and requires manual review.

## Payment and inventory behavior

- GCash transfer references are stored with the order and do not automatically mark payment as received.
- Only an authenticated administrator can manually confirm a GCash payment or record COD cash collection.
- Stock is reserved when an order is placed and restored if that unpaid order is canceled.
- PayMongo order payment status is updated only by a valid signed webhook matching the configured test/live mode, checkout session, amount, and currency. Browser success and cancel redirects never update payment status.
- COD fulfillment can proceed while the payment is pending; confirm payment only after the courier collects the cash.

## Feature testing checklist

- **Catalog:** Browse products; search by name; filter by category; open a detail page; verify sizes, price, image placeholder, and stock status.
- **Cart:** Add different sizes; update quantities; remove a line; verify totals; try a quantity above stock; confirm the cart survives page navigation.
- **Checkout:** Submit missing/invalid name, phone, email, and address; confirm validation; place a GCash order with a transaction reference and a COD order. When PayMongo credentials are configured, complete a test-mode hosted checkout.
- **Customer purchase history:** Open the legacy `public/my-purchases.php` URL and confirm it redirects to the shop. Verify order tracking is available after signing in.
- **Customer accounts:** Verify signed-out visitors see account creation without shop navigation, can register with a valid name, email, and 12+ character password, and can sign in/out. Confirm duplicate emails are rejected and signed-in details carry into checkout.
- **Order tracking:** Verify signed-out visitors are redirected to account creation. After sign-in, move an order to Shipped and verify the clearly labeled demo marker animates; confirm other statuses do not imply a real courier location.
- **GCash payment:** Confirm the order stays Pending until an admin verifies the real transfer; verify a customer reference alone does not mark it paid.
- **Cash on Delivery:** Move a pending COD order through Processing and Shipped; record payment after cash collection; confirm the order can then be completed.
- **PayMongo:** Confirm checkout is disabled without credentials; with test credentials and a public HTTPS webhook, verify that a matching signed paid event marks the order Paid and mismatched or wrong-mode events do not.
- **Admin security:** Log in with the seeded account; try an incorrect password; verify dashboard requires login; submit a form without a valid CSRF token; log out and confirm protected pages redirect.
- **Products:** Create, edit, hide, show, and delete a product; update stock by size; upload valid JPG/PNG/WebP; reject a renamed non-image and an image over 5 MB.
- **Categories:** Create, edit, and delete an unused category; verify a category with products cannot be deleted.
- **Orders:** Search/filter orders; view customer/items/payment details; verify admins can confirm only pending GCash/COD payments and cannot confirm PayMongo references manually.
- **Dashboard:** Verify active product count, low-stock count (5 or fewer across sizes), and recent orders.
