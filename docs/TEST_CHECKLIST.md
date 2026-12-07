# Manual test checklist

Record the observed result and mark pass/fail after running each test. Use a disposable local database for destructive tests.

| ID | Area | Steps | Expected result | Actual result | Pass/fail |
|---|---|---|---|---|---|
| F-01 | forms | Submit registration with missing fields, an invalid email, a short name, and a weak password. | Invalid fields are rejected with accessible, field-specific messages; no account is created. |  |  |
| F-02 | forms | Submit valid registration, then attempt the same email again. | The first account is created; the duplicate is rejected without exposing database details. |  |  |
| F-03 | forms | Enter `<script>alert(1)</script>` in every text field that accepts user input, including search, registration, shipping details, product/category forms, and order-status-related text where available. | The value is safely rejected or displayed as text; no script executes. |  |  |
| F-04 | forms | Submit a checkout form with invalid name, address, phone, and payment values. | Invalid values are rejected server-side and no order is created. |  |  |
| L-01 | links | Open the home page and follow navigation links while logged out and logged in as a customer/admin. | Each link reaches the intended page; admin-only navigation is not shown to other roles. |  |  |
| DB-01 | database | Register, place a test order, and inspect its order and item rows in PostgreSQL. | Stored values match server-validated input and database prices; totals and stock changes are consistent. |  |  |
| DB-02 | database | Attempt an order with insufficient stock, then inspect the database. | Checkout is rejected and neither order rows nor partial stock changes remain. |  |  |
| LOGIN-01 | login | Attempt login with an unknown email, wrong password, and valid customer credentials. | Invalid attempts show the same generic message; valid credentials log in successfully. |  |  |
| LOGIN-02 | login | Enter `' OR 1=1 -- ` in the email field and submit the login form. | Authentication fails; the input is treated as data and no account is accessed. |  |  |
| LOGIN-03 | login | Submit more than five incorrect passwords for one email/IP, then try the correct password during the lock period. | The configured login lock is enforced and no sensitive account information is revealed. |  |  |
| SEARCH-01 | security | Search the shop for `' OR 1=1 -- `. | Search treats the value as data; it returns no unauthorized products or database errors. |  |  |
| CART-01 | cart | Add an item, change its quantity, remove it, then add it again and complete a test checkout. | Cart actions work, totals use database prices, and a successful order reduces stock once. |  |  |
| CART-02 | cart | Try quantities `-1`, `0`, `abc`, greater than 10, and greater than available stock. | Invalid quantities are rejected and the cart/order remains unchanged. |  |  |
| CART-03 | cart | Modify any client-side form values intended to represent a product price before submitting checkout. | The submitted price is ignored; the database price determines the order total. |  |  |
| CART-04 | cart | Open checkout in a logged-out session, then sign in. | Checkout requires authentication and returns to the checkout flow after sign-in. |  |  |
| ADMIN-01 | admin | Open `/admin/` as logged out, as a customer, and as an administrator. | Logged-out users are sent to login, customers are denied, and administrators can access the dashboard. |  |  |
| ADMIN-02 | admin | Add, edit, and deactivate/delete a disposable product; try deleting a product referenced by an order. | Valid changes persist; referenced products are preserved or deactivated safely. |  |  |
| ADMIN-03 | admin | Upload a valid JPG/PNG/WebP, a PHP file renamed `.jpg`, and an image larger than the configured maximum; then replace and delete a valid upload. | Only valid, size-limited images are accepted; images use the public Supabase bucket; replaced/deleted images are removed; executable content is not served or run. |  |  |
| ADMIN-04 | admin | Attempt to delete a category that still contains products. | The action is rejected and the category/products remain intact. |  |  |
| ADMIN-05 | admin | Change an order to each allowed status, then submit an invalid status by editing the request. | Allowed statuses save; invalid status is rejected without changing the order. |  |  |
| SECURITY-01 | security | Submit each state-changing POST form without a CSRF token, then with an invalid token. | Requests are rejected; no state changes occur. |  |  |
| SECURITY-02 | security | Log in as one customer and request another customer's order ID in both order-detail routes. | The other customer's order is not disclosed; the response is a not-found or equivalent non-disclosing result. |  |  |
| SECURITY-03 | security | Submit more than the configured registration and checkout request limits from one IP within the limit window. | Excess requests are rejected or throttled, and normal requests work again after the window. |  |  |
| SECURITY-04 | security | Inspect response headers on home, shop, product, account, checkout, admin, and error pages. | Security headers are present consistently; the CSP permits same-origin assets and images only from the configured exact Supabase project host. |  |  |
| SECURITY-05 | security | Use only the Supabase public anon key to query or write the app tables through the REST API. | Reads and writes are denied because RLS is enabled and no public policies exist. |  |  |
| ACCESS-01 | accessibility | Use only Tab, Shift+Tab, Enter, and Space to navigate and submit forms. | Focus is visible, the skip link works, and all controls are keyboard reachable and operable. |  |  |
| ACCESS-02 | accessibility | Check page headings, image alternatives, form labels, document language, focus indicators, and text contrast. | Headings are meaningful and ordered; controls are labelled; images have useful alt text; language and focus/contrast are appropriate. |  |  |
| RESPONSIVE-01 | responsive | Test home, shop, product, cart, checkout, account, and admin pages at phone, tablet, and desktop widths. | Content remains readable and operable without unintended horizontal scrolling or obscured controls. |  |  |
| ERROR-01 | error handling | Request a missing product/order and submit malformed IDs and invalid form values. | A friendly error is shown; no stack trace, SQL, file path, or secret is exposed. |  |  |
