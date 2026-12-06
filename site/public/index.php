<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/app/store.php';
require $root . '/app/views.php';

function shop_redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function shop_page(string $page, array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        render_page($page, $data);
    }
    exit;
}

function shop_error(int $status, string $message, array $view): never
{
    $view['status'] = $status;
    $view['message'] = $message;
    shop_page('error', $view, $status);
}

$receipt = bin2hex(random_bytes(8));
header('X-Origin-Receipt: ' . $receipt);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
register_shutdown_function(static function () use ($method, $path, $receipt): void {
    if (in_array($path, ['/orders/confirm', '/demo/check'], true)) {
        error_log(json_encode([
            'method' => $method, 'path' => $path, 'status' => http_response_code() ?: 200,
            'origin_receipt' => $receipt,
        ], JSON_UNESCAPED_SLASHES));
    }
});
$view = [
    'catalog' => [], 'categories' => [], 'cart_count' => 0, 'csrf' => '',
    'notice' => '', 'error' => '', 'items' => [], 'total' => 0, 'subtotal' => 0,
    'delivery_fee' => 0, 'courier_fee' => FD_COURIER_FEE,
];

try {
    $dir = getenv('FORMA_DATA_DIR') ?: $root . '/var';
    $rehearsalTimer = $dir . '/rehearsal-until';
    $rehearsalRemaining = is_file($rehearsalTimer) ? (int) filemtime($rehearsalTimer) - time() : 0;
    if ($rehearsalRemaining > 0 || is_file($dir . '/maintenance')) {
        header('Retry-After: ' . ($rehearsalRemaining > 0 ? $rehearsalRemaining : 120));
        $message = $rehearsalRemaining > 0
            ? 'Сейчас не получается открыть каталог и оформить заказ. Попробуйте ещё раз через минуту.'
            : 'Магазин временно на обслуживании. Попробуйте зайти чуть позже.';
        shop_error(503, $message, $view);
    }
    if ($path === '/delivery' && isset($_GET['path']) && in_array($method, ['GET', 'HEAD'], true)) {
        if ($_GET['path'] !== FD_PICKUP_CITY_MAP) {
            shop_error(400, 'Неизвестная ссылка на карту пункта самовывоза.', $view);
        }
        shop_redirect(FD_PICKUP_BUILDING_MAP);
    }
    if ($path === '/demo/check' && in_array($method, ['GET', 'HEAD'], true) && ($_GET['mark'] ?? '') === 'WAF-DEMO-01') {
        header('Content-Type: application/json; charset=utf-8');
        if ($method !== 'HEAD') {
            echo json_encode(['mark' => 'WAF-DEMO-01', 'origin_receipt' => $receipt], JSON_THROW_ON_ERROR);
        }
        exit;
    }
    shop_session($dir);
    $db = shop_db($dir);
    $products = require $root . '/app/catalog.php';
    $catalog = shop_available($db, $products);
    $items = shop_cart_items($catalog, $_SESSION['cart']);
    $view['catalog'] = $catalog;
    $view['categories'] = array_values(array_unique(array_column($catalog, 'category')));
    $view['items'] = $items;
    $view['cart_count'] = array_sum(array_column($items, 'quantity'));
    $view['total'] = array_sum(array_column($items, 'subtotal'));
    $view['subtotal'] = $view['total'];
    $view['csrf'] = $_SESSION['csrf'];
    $view['order_token'] = $_SESSION['order_token'];
    $view['form'] = shop_order_form([]);
    $view['notice'] = $_SESSION['notice'] ?? '';
    unset($_SESSION['notice']);

    if (in_array($method, ['GET', 'HEAD'], true)) {
        if ($path === '/') {
            shop_page('home', $view);
        }
        if ($path === '/catalog') {
            $category = shop_value($_GET, 'category');
            $search = shop_value($_GET, 'q');
            $sort = shop_value($_GET, 'sort', 'new');
            $filtered = array_filter($catalog, static function ($item) use ($category, $search) {
                if ($category !== '' && $item['category'] !== $category) {
                    return false;
                }
                return $search === '' || (strlen($search) <= 240 && preg_match('~' . preg_quote($search, '~') . '~iu', implode(' ', [
                    $item['name'], $item['category'], $item['color'], $item['material'],
                ])) === 1);
            });
            if (in_array($sort, ['price-asc', 'price-desc'], true)) {
                uasort($filtered, static fn($a, $b) => ($a['price'] <=> $b['price']) * ($sort === 'price-asc' ? 1 : -1));
            } else {
                $sort = 'new';
            }
            shop_page('catalog', $view + ['category' => $category, 'q' => $search, 'sort' => $sort, 'products' => $filtered]);
        }
        if (preg_match('~^/product/([a-z0-9-]+)$~D', $path, $m) && isset($catalog[$m[1]])) {
            shop_page('product', $view + ['slug' => $m[1], 'product' => $catalog[$m[1]]]);
        }
        if ($path === '/cart') {
            shop_page('cart', $view);
        }
        if ($path === '/checkout') {
            if (!$items) { shop_redirect('/cart'); }
            shop_page('checkout', $view);
        }
        if (preg_match('~^/order/(FD-[0-9]{6,18})$~D', $path, $m)) {
            $order = shop_read_order($db, $m[1], $_SESSION['owner']);
            if ($order) { shop_page('order', $view + ['order' => $order]); }
        }
        if ($path === '/about' || $path === '/delivery') {
            shop_page(substr($path, 1), $view);
        }
        shop_error(404, 'Такой страницы нет. Коллекцию можно открыть в каталоге.', $view);
    }

    $actions = ['/cart/add' => 'add', '/cart/update' => 'update', '/cart/remove' => 'remove'];
    if ($method !== 'POST' || (!isset($actions[$path]) && $path !== '/orders/confirm')) {
        shop_error(405, 'Это действие недоступно.', $view);
    }
    if (!hash_equals($_SESSION['csrf'], shop_value($_POST, 'csrf'))) {
        shop_error(403, 'Сессия изменилась. Откройте корзину и повторите действие.', $view);
    }
    if (isset($actions[$path])) {
        $action = $actions[$path];
        try {
            $_SESSION['notice'] = shop_change_cart($action, $catalog, $_POST);
        } catch (ShopInput $e) {
            $view['error'] = $e->getMessage();
            $slug = shop_value($_POST, 'slug');
            if ($action === 'add' && isset($catalog[$slug])) {
                shop_page('product', $view + ['slug' => $slug, 'product' => $catalog[$slug]], 422);
            }
            shop_page('cart', $view, 422);
        }
        shop_redirect('/cart');
    }

    $form = shop_order_form($_POST);
    $token = shop_value($_POST, 'order_token');
    try {
        $number = shop_place_order($db, $products, $form, $token);
    } catch (ShopInput $e) {
        $view['error'] = $e->getMessage();
        $view['form'] = $form;
        $view['delivery_fee'] = $form['delivery'] === 'courier' ? FD_COURIER_FEE : 0;
        shop_page('checkout', $view, 422);
    }
    if (hash_equals($_SESSION['order_token'], $token)) {
        $_SESSION['cart'] = [];
        $_SESSION['order_token'] = bin2hex(random_bytes(24));
    }
    shop_redirect('/order/' . $number);
} catch (Throwable $e) {
    error_log('Shop error [' . $receipt . ']: ' . $e->getMessage());
    shop_error(500, 'Не удалось загрузить магазин. Попробуйте немного позже.', $view);
}
