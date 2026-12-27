# Caisse

A cash register for a café, made with Symfony 6.4. We can use it in two ways:

- **The pages** (Twig), for a person with a browser
- **The REST API** (JSON), for another program

The two use the same services, so they have the same rules.

## What you need

- PHP 8.1 or more, with the extensions `bcmath`, `openssl` and `pdo_mysql`
- Composer
- MySQL or MariaDB (XAMPP is fine)

## Install

The commands are for PowerShell. Run them in the project folder.

**1. Install the bundles**

```powershell
composer install
```

**2. Write your secrets**

Create a file `.env.local` (replace the values with your own long random texts):

```
APP_SECRET=write-a-long-random-text
JWT_PASSPHRASE=write-another-long-random-text
```

Create a file `.env.test.local` for the tests, with the **same** passphrase:

```
JWT_PASSPHRASE=write-another-long-random-text
```

Git ignores these two files. Never commit them.

The database address is in `.env`: user `root`, no password, database `caisse`. If yours is different, copy the line `DATABASE_URL` into the two files above and change it there.

**3. Create the JWT keys**

With XAMPP on Windows, first tell PHP where the OpenSSL configuration is:

```powershell
$env:OPENSSL_CONF = "C:\xampp\php\extras\openssl\openssl.cnf"
```

```powershell
php bin/console lexik:jwt:generate-keypair
```

**4. Create the database and its tables**

```powershell
php bin/console doctrine:database:create
```

```powershell
php bin/console doctrine:migrations:migrate --no-interaction
```

**5. Create the first admin** (the command asks for the password)

```powershell
php bin/console app:create-admin admin admin@cafe.tn
```

**6. Start the server**

```powershell
php -S 127.0.0.1:8000 -t public
```

Open `http://127.0.0.1:8000` and log in with your admin. The API is at `http://127.0.0.1:8000/api`.

## Run the tests

The tests use another database, `caisse_test`. Create it once:

```powershell
php bin/console doctrine:database:create --env=test
```

```powershell
php bin/console doctrine:migrations:migrate --env=test --no-interaction
```

Then run all the tests:

```powershell
php bin/phpunit --testdox
```

Two tests show a full day in the café. They are the best tests to read first:

- `tests/FullDayPageTest.php`: with the pages
- `tests/FullDayTest.php`: the same day with the API

## Postman

1. In Postman, import `postman/caisse.postman_collection.json`.
2. In the variables of the collection, write the username and the password of your admin.
3. Send the requests from top to bottom, or run the full collection. The tokens and the ids are saved automatically.

The requests create real data in the database `caisse`.

## How the code works

```
Request > Controller > Service > Repository > Database
```

| Folder | What is inside |
|---|---|
| `src/Controller` | The API: reads the request and returns the JSON. Short, no rules |
| `src/Controller/Page` | The pages: reads the form and shows a Twig page. Short, no rules |
| `src/Form` | The fields of each form |
| `src/Service` | All the business rules |
| `src/Repository` | Reads the database |
| `src/Entity` | The tables, and simple calculations (total, change, difference) |
| `src/Enum` | The status of an order: OPEN, PAID, CANCELLED |
| `src/Security` | The login of the pages |
| `src/EventListener` | Changes every error of the API into JSON |
| `src/Command` | Creates the first admin |
| `templates` | The Twig pages |
| `public/css/app.css` | The style of the pages |

## The relations

- Category 1:N Product
- Product 1:N OrderItem
- Order 1:N OrderItem
- CafeTable 1:N Order
- Order 1:N Payment
- CashSession 1:N Payment
- User 1:N CashSession

`CashPayment` and `CardPayment` are the children of `Payment`, in one table (SINGLE_TABLE).

There is no relation between Order and User, because it would make a loop between the tables. The order only keeps a copy of the waiter's username.

## Who can do what

| | Admin | Waiter | Cashier |
|---|---|---|---|
| Users (read and change) | yes | no | no |
| Change categories, products, tables | yes | no | no |
| Change orders | no | yes | no |
| Payments and cash sessions | no | yes | yes |
| Read everything except the users | yes | yes | yes |

## The pages

After the login, the browser keeps a session (a cookie). The pages do not use the token.

| Address | What we do there |
|---|---|
| `/login`, `/logout` | Log in and log out |
| `/` | The home page |
| `/admin/products`, `/admin/categories`, `/admin/tables`, `/admin/users` | The admin lists, adds, edits and deletes |
| `/orders` | See the tables, open an order |
| `/orders/{id}` | See an order and its total, add and remove products, cancel |
| `/payments/cash/{orderId}`, `/payments/card/{orderId}` | Pay an order |
| `/cash-sessions` | See the cash sessions |
| `/cash-sessions/new` | Open a cash session |
| `/cash-sessions/{id}` | See the money of a session, close it and see the difference |

When a rule refuses something, the page shows the message of the service.

## The requests of the API

Log in with `POST /api/login` and `{"username": "...", "password": "..."}`. Then send the token with every request:

```
Authorization: Bearer <token>
```

| Address | Methods |
|---|---|
| `/api/users`, `/api/categories`, `/api/products`, `/api/tables` | GET, POST |
| The same addresses with `/{id}` | GET, PUT, DELETE |
| `/api/orders` | GET, POST |
| `/api/orders/{id}` | GET |
| `/api/orders/{id}/items` | POST |
| `/api/orders/{id}/items/{itemId}` | DELETE |
| `/api/orders/{id}/cancel` | PUT |
| `/api/cash-sessions` | GET, POST |
| `/api/cash-sessions/{id}` | GET |
| `/api/cash-sessions/{id}/close` | PUT |
| `/api/payments` | GET, POST |
| `/api/payments/{id}` | GET |

The prices are texts with 3 decimals, like `"2.500"`. They are never floats, because a float is not exact. The calculations use BCMath.

## The errors of the API

Every error is in JSON: `{"code": 409, "message": "This table already has an open order."}`

| Code | Meaning |
|---|---|
| 400 | Wrong data |
| 401 | Not logged in |
| 403 | Not allowed |
| 404 | Not found |
| 405 | This address does not accept this method |
| 409 | Refused by a business rule |
