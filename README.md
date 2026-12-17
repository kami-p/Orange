# Orange Tech 📱

A web application for selling and managing telecom products and services online. Customers order, technicians handle interventions and an administrator runs the catalogue and business.

Built during an internship at Espacenet, an Orange Maroc partner agency, as part of a DUT in Web Design and Digital Marketing at École Supérieure de Technologie d'Oujda (2025-2026). The interface is in French.

## Features

**Visitors** can browse products, services and prices without an account.

**Customers** can
- sign up, log in and edit their profile
- add items to a cart and place an order
- choose cash, card or PayPal (card and PayPal are simulated, no money is taken)
- follow, cancel or reorder orders
- rate and review products and services

**Technicians** can
- accept available interventions
- mark them as completed
- view their history and manage their profile

**Administrators** can
- view orders, revenue and customer statistics
- manage orders, customers, products, services, promotions and technicians
- moderate reviews

## Built with

- HTML, CSS and JavaScript (AJAX with `fetch`)
- PHP with PDO
- MySQL
- XAMPP for local development, InfinityFree for hosting

## Project structure

```
index.php      Home page, catalogue and checkout
admin/         Administration panel
client/        Authentication, cart and customer profile
livreur/       Technician area
includes/      Shared header and footer
css/  js/      Styles and scripts
uploads/       Images
db_config.php  Database connection
```

## Running locally

1. Install [XAMPP](https://www.apachefriends.org/) and start Apache and MySQL.
2. Copy the project into the `htdocs` folder.
3. Create a database named `orange_db`. The SQL file is not included in this repository.
4. Open the project folder in your browser through `http://localhost/`.

For production, set your own host, database and user in `db_config.php`, and create `db_secret.php` (never commit it):

```php
<?php
define('DB_PASS', 'your-database-password');
```

## Author

LAAOUJ Mohamed Reda, supervised by Mr. ELAOUISSI Mouad.
