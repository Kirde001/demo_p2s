<?php
declare(strict_types=1);

const FD_COURIER_FEE = 450;
const FD_PICKUP_ADDRESS = 'Санкт-Петербург, Лиговский проспект, 74';
const FD_PICKUP_CITY_MAP = 'https://yandex.ru/maps/2/';
const FD_PICKUP_BUILDING_MAP = FD_PICKUP_CITY_MAP . 'saint-petersburg/house/ligovskiy_prospekt_74/Z0kYdQJlTEcHQFtjfXVzc3xhYQ==/';
const FD_PROMO_CODE = 'SELECTEL-20';
const FD_PROMO_PERCENT = 20;

final class ShopInput extends RuntimeException {}

function shop_db(string $dir): PDO
{
    $db = new PDO('sqlite:' . $dir . '/shop.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('PRAGMA foreign_keys=ON');
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 2) {
        $db->exec('BEGIN IMMEDIATE');
        try {
            $version = (int)$db->query('PRAGMA user_version')->fetchColumn();
            if ($version === 0) {
                $db->exec("CREATE TABLE IF NOT EXISTS orders (
                    id INTEGER PRIMARY KEY,
                    owner TEXT NOT NULL,
                    request_token TEXT NOT NULL UNIQUE,
                    created_at TEXT NOT NULL,
                    name TEXT NOT NULL,
                    email TEXT NOT NULL,
                    delivery TEXT NOT NULL,
                    address TEXT NOT NULL,
                    delivery_fee INTEGER NOT NULL,
                    subtotal INTEGER NOT NULL,
                    total INTEGER NOT NULL
                )");
                $db->exec("CREATE TABLE IF NOT EXISTS order_items (
                    order_id INTEGER NOT NULL REFERENCES orders(id),
                    slug TEXT NOT NULL,
                    size TEXT NOT NULL,
                    name TEXT NOT NULL,
                    color TEXT NOT NULL,
                    image TEXT NOT NULL,
                    price INTEGER NOT NULL,
                    quantity INTEGER NOT NULL CHECK(quantity > 0),
                    PRIMARY KEY (order_id, slug, size)
                )");
                $db->exec("CREATE TABLE IF NOT EXISTS sold (
                    slug TEXT NOT NULL,
                    size TEXT NOT NULL,
                    quantity INTEGER NOT NULL CHECK(quantity > 0),
                    PRIMARY KEY (slug, size)
                )");
            }
            if ($version < 2) {
                $db->exec("ALTER TABLE orders ADD COLUMN promo_code TEXT NOT NULL DEFAULT ''");
                $db->exec('ALTER TABLE orders ADD COLUMN discount INTEGER NOT NULL DEFAULT 0');
                $db->exec('PRAGMA user_version=2');
            }
            $db->exec('COMMIT');
        } catch (Throwable $e) {
            $db->exec('ROLLBACK');
            throw $e;
        }
    }
    return $db;
}

function shop_session(string $dir): void
{
    $sessions = $dir . '/sessions';
    if (!is_dir($sessions) && !@mkdir($sessions, 0700, true) && !is_dir($sessions)) {
        throw new RuntimeException('Cannot create the session directory');
    }
    ini_set('session.use_strict_mode', '0');
    ini_set('session.use_only_cookies', '0');
    session_save_path($sessions);
    session_name('PHPSESSID');
    session_set_cookie_params([
        'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    if (!session_start()) {
        throw new RuntimeException('Cannot start a customer session');
    }
    $_SESSION['owner'] ??= bin2hex(random_bytes(24));
    $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
    $_SESSION['order_token'] ??= bin2hex(random_bytes(24));
    $_SESSION['cart'] ??= [];
}

function shop_available(PDO $db, array $catalog): array
{
    foreach ($db->query('SELECT slug, size, quantity FROM sold') as $row) {
        $slug = $row['slug'];
        $size = $row['size'];
        if (isset($catalog[$slug]['sizes'][$size])) {
            $catalog[$slug]['sizes'][$size] = max(0, $catalog[$slug]['sizes'][$size] - (int)$row['quantity']);
        }
    }
    return $catalog;
}

function shop_value(array $input, string $field, string $default = ''): string
{
    $value = $input[$field] ?? $default;
    return is_string($value) ? trim($value) : '';
}

function shop_cart_items(array $catalog, array $cart): array
{
    $items = [];
    foreach ($cart as $slug => $sizes) {
        if (!isset($catalog[$slug])) {
            continue;
        }
        $product = $catalog[$slug];
        foreach ($sizes as $size => $quantity) {
            $items[] = [
                'slug' => $slug, 'size' => (string)$size, 'quantity' => $quantity,
                'product' => $product, 'available' => $product['sizes'][$size] ?? 0,
                'subtotal' => $quantity * $product['price'],
            ];
        }
    }
    return $items;
}

function shop_change_cart(string $action, array $catalog, array $input): string
{
    $slug = shop_value($input, 'slug');
    $size = shop_value($input, 'size');
    $current = $_SESSION['cart'][$slug][$size] ?? 0;
    if ($action !== 'add' && $current === 0) {
        throw new ShopInput('Этой позиции уже нет в корзине. Обновите страницу.');
    }
    if ($action === 'remove') {
        $quantity = 0;
    } else {
        if (!isset($catalog[$slug]['sizes'][$size])) {
            throw new ShopInput('Выберите размер из списка.');
        }
        $raw = shop_value($input, 'quantity', $action === 'add' ? '1' : '');
        if (!preg_match('/\A(?:0|[1-9][0-9]?)\z/', $raw) || ($action === 'add' && (int)$raw === 0)) {
            throw new ShopInput('Укажите целое количество от 1 до 99. Чтобы убрать позицию, нажмите «Удалить».');
        }
        $quantity = (int)$raw + ($action === 'add' ? $current : 0);
        $stock = $catalog[$slug]['sizes'][$size];
        if ($quantity > $stock || $quantity > 99) {
            throw new ShopInput('Доступное количество этого размера: ' . min(99, $stock) . '.');
        }
    }
    if ($quantity === 0) {
        unset($_SESSION['cart'][$slug][$size]);
        if (empty($_SESSION['cart'][$slug])) {
            unset($_SESSION['cart'][$slug]);
        }
    } else {
        $_SESSION['cart'][$slug][$size] = $quantity;
    }
    if ($quantity !== $current) {
        $_SESSION['order_token'] = bin2hex(random_bytes(24));
    }
    return $action === 'add' ? 'Товар добавлен в корзину.' : 'Корзина обновлена.';
}

function shop_order_form(array $input): array
{
    $promo = $input['promo_code'] ?? '';
    return [
        'name' => shop_value($input, 'name'),
        'email' => shop_value($input, 'email'),
        'delivery' => shop_value($input, 'delivery', 'pickup'),
        'address' => shop_value($input, 'address'),
        'promo_code' => is_string($promo) ? $promo : null,
    ];
}

function shop_validate_form(array $form): void
{
    if (!preg_match('/\A[^\p{C}]{2,100}\z/u', $form['name'])) {
        throw new ShopInput('Введите имя получателя длиной от 2 до 100 символов.');
    }
    if (strlen($form['email']) > 254 || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        throw new ShopInput('Проверьте адрес электронной почты.');
    }
    if (!in_array($form['delivery'], ['pickup', 'courier'], true)) {
        throw new ShopInput('Выберите способ получения заказа.');
    }
    if ($form['delivery'] === 'courier' && !preg_match('/\A[^\p{C}]{4,300}\z/u', $form['address'])) {
        throw new ShopInput('Введите улицу и номер дома в Санкт-Петербурге.');
    }
    if ($form['promo_code'] !== '' && $form['promo_code'] !== FD_PROMO_CODE) {
        throw new ShopInput('Такого промокода нет. Проверьте написание или очистите поле.');
    }
}

function shop_promo_discount(int $subtotal, string $promoCode): int
{
    return $promoCode === FD_PROMO_CODE ? intdiv($subtotal * FD_PROMO_PERCENT, 100) : 0;
}

function shop_order_number(int $id): string
{
    return sprintf('FD-%06d', $id);
}

function shop_place_order(PDO $db, array $rawCatalog, array $form, string $token): string
{
    if (!preg_match('/\A[a-f0-9]{48}\z/', $token)) {
        throw new ShopInput('Обновите страницу оформления и подтвердите заказ ещё раз.');
    }
    // Acquire SQLite's writer lock before checking the last available units.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $existing = $db->prepare('SELECT id FROM orders WHERE owner = ? AND request_token = ?');
        $existing->execute([$_SESSION['owner'], $token]);
        $oldId = $existing->fetchColumn();
        if ($oldId !== false) {
            $db->exec('COMMIT');
            return shop_order_number((int)$oldId);
        }
        if (!hash_equals($_SESSION['order_token'], $token)) {
            throw new ShopInput('Корзина изменилась. Проверьте состав и подтвердите заказ ещё раз.');
        }
        shop_validate_form($form);
        $items = shop_cart_items(shop_available($db, $rawCatalog), $_SESSION['cart']);
        if (!$items) {
            throw new ShopInput('Корзина пуста. Добавьте товар перед оформлением.');
        }
        foreach ($items as $item) {
            if ($item['quantity'] > $item['available']) {
                throw new ShopInput('Остаток изменился: ' . $item['product']['name'] . ', размер ' . $item['size']
                    . '. Доступно: ' . $item['available'] . '. Измените количество в корзине.');
            }
        }
        $subtotal = array_sum(array_column($items, 'subtotal'));
        $discount = shop_promo_discount($subtotal, $form['promo_code']);
        $fee = $form['delivery'] === 'courier' ? FD_COURIER_FEE : 0;
        $save = $db->prepare('INSERT INTO orders
            (owner, request_token, created_at, name, email, delivery, address, delivery_fee, subtotal, promo_code, discount, total)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $save->execute([$_SESSION['owner'], $token, gmdate('c'), $form['name'], $form['email'],
            $form['delivery'], $form['delivery'] === 'courier' ? $form['address'] : '', $fee,
            $subtotal, $form['promo_code'], $discount, $subtotal - $discount + $fee]);
        $id = (int)$db->lastInsertId();
        $line = $db->prepare('INSERT INTO order_items
            (order_id, slug, size, name, color, image, price, quantity) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $sold = $db->prepare('INSERT INTO sold (slug,size,quantity) VALUES (?,?,?)
            ON CONFLICT (slug,size) DO UPDATE SET quantity = quantity + excluded.quantity');
        foreach ($items as $item) {
            $product = $item['product'];
            $line->execute([$id, $item['slug'], $item['size'], $product['name'], $product['color'],
                $product['image'], $product['price'], $item['quantity']]);
            $sold->execute([$item['slug'], $item['size'], $item['quantity']]);
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    return shop_order_number($id);
}

function shop_read_order(PDO $db, string $number, string $owner): ?array
{
    $id = (int)substr($number, 3);
    if ($number !== shop_order_number($id)) {
        return null;
    }
    $stmt = $db->prepare('SELECT id, created_at, name, email, delivery, address, delivery_fee, subtotal, promo_code, discount, total
        FROM orders WHERE id = ? AND owner = ?');
    $stmt->execute([$id, $owner]);
    $order = $stmt->fetch();
    if (!$order) {
        return null;
    }
    $stmt = $db->prepare('SELECT slug, name, color, size, price, quantity, image,
        price * quantity AS subtotal FROM order_items WHERE order_id = ? ORDER BY rowid');
    $stmt->execute([$id]);
    $order['items'] = $stmt->fetchAll();
    $order['number'] = $number;
    return $order;
}
