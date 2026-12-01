<?php
declare(strict_types=1);

function fd_e(mixed $v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function fd_price(int $v): string { return number_format($v, 0, ',', ' ') . ' ₽'; }
function fd_href(string $slug): string { return '/product/' . rawurlencode($slug); }
function fd_cat(string $category): string { return '/catalog?' . http_build_query(['category' => $category]); }
function fd_wordmark(): void { ?><span class="wordmark">форма<span class="logo-divider" aria-hidden="true"></span>дня</span><?php }
function fd_arrow(): void { ?><span class="arrow" aria-hidden="true">↗</span><?php }
function fd_token(array $v): void { ?><input type="hidden" name="csrf" value="<?= fd_e($v['csrf']) ?>"><?php }
function fd_card(string $slug, array $p): void { ?>
<a class="product-card" href="<?= fd_e(fd_href($slug)) ?>">
    <div class="card-photo"><img src="<?= fd_e($p['image']) ?>" alt="<?= fd_e($p['alt']) ?>" loading="lazy" width="540" height="700"></div>
    <div class="card-title"><h3><?= fd_e($p['name']) ?></h3><span><?= fd_price($p['price']) ?></span></div>
    <span class="subtle"><?= fd_e($p['color']) ?></span>
</a><?php }

function fd_home(array $v): void { ?>
<section class="hero" aria-labelledby="campaign">
  <img class="hero-image" src="/media/hero.jpg" alt="Молочный джемпер из коллекции на модели" fetchpriority="high" width="1920" height="1280">
  <div class="hero-content">
    <p class="eyebrow"><i class="red-dot"></i>Коллекция осень / зима 2026</p>
    <h1 id="campaign">Между<br> <em>сезонами</em></h1>
    <p class="hero-desc">Мягкий трикотаж и свободные силуэты<br> для жизни в городе.</p>
    <a class="button primary hero-cta" href="/catalog">Смотреть коллекцию <span aria-hidden="true">→</span></a>
  </div>
  <?php if (isset($v['catalog']['jumper-mel'])): ?><a href="/product/jumper-mel" class="hero-credit"><span class="credit-line"></span>Джемпер на модели <?php fd_arrow(); ?></a><?php endif ?>
</section>
<section class="wrap product-section" aria-labelledby="home-selection">
    <div class="section-head"><div><p class="eyebrow red">Каталог</p><h2 id="home-selection">Выбор марки</h2></div><a class="line-link" href="/catalog">Все вещи <?php fd_arrow(); ?></a></div>
    <div class="cards"><?php foreach (array_slice($v['catalog'], 0, 4, true) as $slug => $product) { fd_card($slug, $product); } ?></div>
</section><?php }

function fd_catalog(array $v): void {
    $current = $v['category']; ?>
<section class="wrap shop-section">
    <nav class="crumb" aria-label="Хлебные крошки"><a href="/">Главная</a><span>/</span>Каталог</nav>
    <div class="section-head"><div><p class="eyebrow red">Форма дня</p><h1>Каталог</h1></div></div>
    <form method="get" action="/catalog" class="catalog-tools">
       <label class="search-field" for="catalog-search"><span class="search-icon" aria-hidden="true"></span><input type="search" name="q" id="catalog-search" aria-label="Поиск по каталогу" placeholder="Поиск по каталогу" value="<?= fd_e($v['q']) ?>"></label>
       <label class="sort-field">Сортировка <select name="sort"><option value="new" <?= $v['sort']==='new'?'selected':'' ?>>Порядок коллекции</option><option value="price-asc" <?= $v['sort']==='price-asc'?'selected':'' ?>>Сначала дешевле</option><option value="price-desc" <?= $v['sort']==='price-desc'?'selected':'' ?>>Сначала дороже</option></select></label>
       <?php if ($current !== ''): ?><input name="category" type="hidden" value="<?= fd_e($current) ?>"><?php endif ?>
       <button class="button compact" type="submit">Применить</button>
    </form>
    <nav class="filters" aria-label="Категории"><?php foreach (array_merge([''], $v['categories']) as $c):
        $params = array_filter(['category'=>$c,'q'=>$v['q'],'sort'=>$v['sort']==='new'?'':$v['sort']], static fn($val) => $val!=='');
        ?><a href="/catalog<?= $params ? '?'.fd_e(http_build_query($params)) : '' ?>" <?= $current===$c?'aria-current="page"':'' ?>><?= fd_e($c ?: 'Все вещи') ?></a><?php endforeach ?></nav>
    <?php if ($v['products']): ?><div class="cards catalog-cards"><?php foreach ($v['products'] as $slug=>$p) {fd_card($slug,$p);} ?></div>
    <?php else: ?><div class="empty"><h2>Вещи не найдены</h2><p>Попробуйте другой запрос или откройте весь каталог.</p><a class="line-link" href="/catalog">Сбросить фильтры <?php fd_arrow(); ?></a></div><?php endif ?>
</section><?php }

function fd_product(array $v): void {
    $p=$v['product'];$slug=$v['slug'];$available=array_filter($p['sizes'],static fn($n)=>$n>0); ?>
<div class="wrap shop-section">
  <nav class="crumb" aria-label="Хлебные крошки"><a href="/catalog">Каталог</a><span>/</span><a href="<?= fd_e(fd_cat($p['category'])) ?>"><?= fd_e($p['category']) ?></a><span>/</span><?= fd_e($p['name']) ?></nav>
  <div class="product-layout"><div class="detail-photo"><img src="<?= fd_e($p['image']) ?>" alt="<?= fd_e($p['alt']) ?>" width="850" height="1080"></div>
    <section class="detail-info"><p class="eyebrow red"><?= fd_e($p['category']) ?></p><h1><?= fd_e($p['name']) ?></h1><p class="detail-price"><?= fd_price($p['price']) ?></p>
      <p class="detail-text"><?= fd_e($p['description']) ?></p><p class="detail-color"><strong>Цвет</strong><span><?= fd_e($p['color']) ?></span></p>
      <form method="post" action="/cart/add">
        <?php fd_token($v); ?><input name="slug" type="hidden" value="<?= fd_e($slug) ?>"><input name="quantity" type="hidden" value="1">
        <fieldset class="sizes"><legend>Размер</legend><div class="size-options"><?php foreach ($p['sizes'] as $size=>$stock): ?><label><input type="radio" name="size" value="<?= fd_e($size) ?>" <?= $stock>0?'required':'disabled' ?> <?= $stock>0&&count($available)===1?'checked':'' ?>><span><?= fd_e($size) ?></span></label><?php endforeach ?></div></fieldset>
        <button class="button primary wide" type="submit" <?= $available?'':'disabled' ?>><?= $available?'Добавить в корзину':'Нет в наличии' ?><span aria-hidden="true">→</span></button>
      </form>
      <div class="details"><details><summary>Состав и уход</summary><p><?= fd_e($p['material']) ?></p><p><?= fd_e($p['care']) ?></p></details>
        <details><summary>Доставка и самовывоз</summary><p>Самовывоз в Санкт-Петербурге — бесплатно. Доставка курьером по городу — <?= fd_price(450) ?>.</p><a class="line-link" href="/delivery">Подробнее <?php fd_arrow(); ?></a></details></div>
    </section></div>
</div><?php }

function fd_cart(array $v): void { ?>
<div class="wrap shop-section">
  <nav class="crumb" aria-label="Хлебные крошки"><a href="/catalog">Каталог</a><span>/</span>Корзина</nav>
  <div class="section-head"><div><p class="eyebrow red">Ваш заказ</p><h1>Корзина</h1></div></div>
  <?php if (!$v['items']): ?><div class="empty"><h2>Пока здесь пусто</h2><p>Выберите вещь и подходящий размер в каталоге.</p><a class="button primary" href="/catalog">Перейти в каталог <span aria-hidden="true">→</span></a></div>
  <?php else: ?><div class="purchase-layout"><div class="cart-list"><?php foreach ($v['items'] as $item):
    $p=$item['product'];$slug=$item['slug'];$sz=$item['size']; ?>
    <article class="cart-row">
      <a class="cart-image" href="<?= fd_e(fd_href($slug)) ?>"><img src="<?= fd_e($p['image']) ?>" alt="<?= fd_e($p['alt']) ?>"></a>
      <div class="cart-detail"><h2><a href="<?= fd_e(fd_href($slug)) ?>"><?= fd_e($p['name']) ?></a></h2><p class="subtle"><?= fd_e($p['color']) ?> · Размер <?= fd_e($sz) ?></p><p><?= fd_price($p['price']) ?> за шт.</p>
        <form method="post" action="/cart/update" class="qty-form"><?php fd_token($v) ?><input type="hidden" name="slug" value="<?= fd_e($slug) ?>"><input type="hidden" name="size" value="<?= fd_e($sz) ?>"><label>Количество <input name="quantity" type="number" inputmode="numeric" min="0" max="<?= (int)$p['sizes'][$sz] ?>" required value="<?= (int)$item['quantity'] ?>"></label><button class="quiet" type="submit">Обновить</button></form>
        <form action="/cart/remove" method="post"><?php fd_token($v) ?><input type="hidden" name="slug" value="<?= fd_e($slug) ?>"><input type="hidden" name="size" value="<?= fd_e($sz) ?>"><button type="submit" class="quiet faded">Удалить</button></form></div>
      <strong class="line-total"><?= fd_price($item['subtotal']) ?></strong>
    </article>
  <?php endforeach ?></div>
  <aside class="summary"><h2>Сумма заказа</h2><div class="sumline"><span>Товары</span><span><?= fd_price($v['subtotal']) ?></span></div><p class="subtle">Способ получения можно выбрать при оформлении.</p>
  <div class="sumline sumtotal"><strong>Итого за товары</strong><strong><?= fd_price($v['subtotal']) ?></strong></div><a class="button primary wide" href="/checkout">К оформлению <span aria-hidden="true">→</span></a><a class="line-link" href="/catalog">Продолжить покупки <?php fd_arrow(); ?></a></aside>
  </div><?php endif ?>
</div><?php }


function fd_checkout(array $v): void {
    $form = $v['form'];
    $isCourier = $form['delivery'] === 'courier';
    $fee = $v['courier_fee'];
    $discount = shop_promo_discount($v['subtotal'], $form['promo_code'] ?? '');
    $promoDiscount = shop_promo_discount($v['subtotal'], FD_PROMO_CODE); ?>
<section class="wrap shop-section">
  <nav class="crumb" aria-label="Хлебные крошки"><a href="/cart">Корзина</a><span>/</span>Оформление</nav>
  <div class="section-head"><div><p class="eyebrow red">Ваш заказ</p><h1>Оформление</h1></div></div>
  <form method="post" action="/orders/confirm" class="purchase-layout" id="checkout-form">
    <?php fd_token($v); ?><input type="hidden" name="order_token" value="<?= fd_e($v['order_token']) ?>">
    <div class="checkout-fields">
      <fieldset><legend>Контактные данные</legend>
        <label class="form-field">Имя <input name="name" autocomplete="name" required maxlength="100" value="<?= fd_e($form['name']) ?>"></label>
        <label class="form-field">Электронная почта <input type="email" name="email" autocomplete="email" required maxlength="254" value="<?= fd_e($form['email']) ?>"></label>
      </fieldset>
      <fieldset><legend>Получение</legend>
        <label class="radio-line"><input type="radio" name="delivery" value="pickup" required <?= $isCourier?'':'checked' ?>><span>Самовывоз в Санкт-Петербурге</span><strong>Бесплатно</strong></label>
        <label class="radio-line"><input type="radio" name="delivery" value="courier" <?= $isCourier?'checked':'' ?>><span>Курьер по Санкт-Петербургу</span><strong><?= fd_price($fee) ?></strong></label>
        <label class="form-field" id="address-field">Адрес для курьерской доставки <input name="address" autocomplete="street-address" maxlength="300" value="<?= fd_e($form['address']) ?>" placeholder="Улица, дом, квартира"></label>
      </fieldset>
      <fieldset><legend>Скидка</legend>
        <label class="form-field">Промокод <input name="promo_code" maxlength="32" spellcheck="false" autocomplete="off" aria-describedby="promo-help" value="<?= fd_e($form['promo_code'] ?? '') ?>"></label>
        <p class="form-note" id="promo-help">Промокод для участников встречи <strong><?= fd_e(FD_PROMO_CODE) ?></strong> даёт скидку <?= FD_PROMO_PERCENT ?>% на вещи.</p>
      </fieldset>
    </div>
    <aside class="summary"><h2>Ваш заказ</h2>
      <?php foreach ($v['items'] as $it): ?><div class="summary-item"><span><?= fd_e($it['product']['name']) ?><small><?= fd_e($it['size']) ?> · <?= (int)$it['quantity'] ?> шт.</small></span><strong><?= fd_price($it['subtotal']) ?></strong></div><?php endforeach ?>
      <div class="sumline" id="discount-line" data-promo="<?= fd_e(FD_PROMO_CODE) ?>" data-discount="<?= $promoDiscount ?>" <?= $discount ? '' : 'hidden' ?>><span>Скидка по промокоду</span><strong>−<?= fd_price($promoDiscount) ?></strong></div>
      <div class="sumline"><span>Доставка</span><span id="fee-out"><?= $isCourier?fd_price($fee):'Бесплатно' ?></span></div>
      <div class="sumline sumtotal"><strong>Итого</strong><strong id="total-out" aria-live="polite" data-subtotal="<?= (int)$v['subtotal'] ?>" data-courier="<?= (int)$fee ?>"><?= fd_price($v['subtotal'] - $discount + ($isCourier ? $fee : 0)) ?></strong></div>
      <button class="button primary wide" type="submit">Подтвердить заказ <span aria-hidden="true">→</span></button>
      <p class="form-note">Учебный магазин. Можно указать вымышленные контакты. Заказ сохранится без оплаты и отправки.</p>
    </aside>
  </form>
</section><?php }

function fd_order(array $v): void {
    $o=$v['order']; ?>
<section class="wrap shop-section">
    <p class="eyebrow red">Подтверждение заказа</p><h1>Заказ принят</h1><p class="page-lead">Номер заказа <strong><?= fd_e($o['number']) ?></strong></p>
    <div class="purchase-layout"><div class="order-list"><h2>Состав заказа</h2><?php foreach ($o['items'] as $it): ?>
      <div class="summary-item"><span><strong><?= fd_e($it['name']) ?></strong><small><?= fd_e($it['color']) ?> · Размер <?= fd_e($it['size']) ?> · <?= (int)$it['quantity'] ?> шт.</small></span><span><?= fd_price($it['subtotal']) ?></span></div><?php endforeach ?></div>
      <aside class="summary"><h2>Получение</h2><p><?= fd_e($o['name']) ?><br><?= fd_e($o['email']) ?></p>
      <p><?= $o['delivery']==='courier'?'Курьер по Санкт-Петербургу':'Самовывоз в Санкт-Петербурге' ?><?php if ($o['delivery']==='courier'): ?><br><?= fd_e($o['address']) ?><?php endif ?></p>
      <?php if ($o['discount'] > 0): ?><div class="sumline"><span>Скидка по промокоду <?= fd_e($o['promo_code']) ?></span><strong>−<?= fd_price($o['discount']) ?></strong></div><?php endif ?>
      <div class="sumline"><span>Доставка</span><strong><?= $o['delivery_fee']?fd_price($o['delivery_fee']):'Бесплатно' ?></strong></div>
      <div class="sumline sumtotal"><strong>Итого</strong><strong><?= fd_price($o['total']) ?></strong></div><a class="button primary wide" href="/catalog">Вернуться в каталог <span aria-hidden="true">→</span></a></aside></div>
</section><?php }

function fd_info(string $page): void { ?>
<section class="wrap shop-section prose">
<nav class="crumb" aria-label="Хлебные крошки"><a href="/">Главная</a><span>/</span><?= $page==='about'?'О марке':'Доставка' ?></nav>
<?php if ($page==='about'): ?><p class="eyebrow red">Форма дня</p><h1>О марке</h1><p class="page-lead">«Форма дня» — небольшая петербургская марка повседневной одежды.</p><h2>Городской гардероб</h2><p>В одной коллекции соседствуют свободные жакеты, мягкие джемперы и футболки прямого кроя. Мы собираем гардероб вокруг нескольких привычных силуэтов и спокойных оттенков.</p><a class="button primary" href="/catalog">Смотреть вещи <span aria-hidden="true">→</span></a>
<?php else: ?>
<p class="eyebrow red">Покупателям</p><h1>Доставка</h1>
<p class="page-lead">В корзине можно выбрать самовывоз или доставку по Санкт-Петербургу.</p>
<h2>Самовывоз</h2>
<p>Бесплатно. При выборе самовывоза достаточно имени и электронной почты.</p>
<p>Учебный пункт выдачи<br><?= fd_e(FD_PICKUP_ADDRESS) ?></p>
<a class="button primary" href="/delivery?path=<?= rawurlencode(FD_PICKUP_CITY_MAP) ?>">Показать пункт самовывоза на карте <?php fd_arrow(); ?></a>
<h2>Курьер</h2><p>Доставка по Санкт-Петербургу стоит 450 ₽ за заказ. Укажите улицу, дом и квартиру при оформлении.</p>
<p class="info-note">Витрина работает в учебном режиме. Заказы сохраняются с номером. Оплата, выдача и доставка не выполняются.</p>
<a class="line-link" href="/catalog">В каталог <?php fd_arrow(); ?></a>
<?php endif ?></section><?php }

function render_page(string $page,array $v=[]): void {
    $titles=['home'=>'Городской гардероб','catalog'=>'Каталог','product'=>$v['product']['name']??'Вещь','cart'=>'Корзина','checkout'=>'Оформление','order'=>'Заказ принят','about'=>'О марке','delivery'=>'Доставка','error'=>'Сообщение магазина'];
    $title=$titles[$page]??'Магазин';
    $cartCount=(int)($v['cart_count']??0);
    ?>
<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#fbfaf7"><title><?= fd_e($title) ?> — Форма дня</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg"><link rel="stylesheet" href="/fonts/fonts.css"><link rel="stylesheet" href="/shop.css"><script src="/shop.js" defer></script></head>
<body><a href="#main" class="skip">К содержанию</a>
<header class="site-header"><div class="header-inner">
 <a class="brand" href="/" aria-label="Форма дня — главная"><?php fd_wordmark(); ?></a>
 <nav class="main-nav" aria-label="Основная навигация"><a href="/catalog" <?= in_array($page,['catalog','product'],true)?'aria-current="page"':'' ?>>Каталог</a><a href="/about" <?= $page==='about'?'aria-current="page"':'' ?>>О марке</a><a href="/delivery" <?= $page==='delivery'?'aria-current="page"':'' ?>>Доставка</a></nav>
 <div class="header-utils"><a class="search-link" aria-label="Поиск по каталогу" href="/catalog#catalog-search"><span class="search-icon" aria-hidden="true"></span></a><a class="cart-link" href="/cart" aria-label="Корзина, товаров: <?= $cartCount ?>"><span class="bag-icon" aria-hidden="true"></span><span class="cart-label">Корзина</span><span class="count"><?= $cartCount ?></span></a>
  <details class="mobile-nav"><summary aria-label="Меню"><span aria-hidden="true"></span></summary><nav aria-label="Мобильная навигация"><a href="/catalog">Каталог</a><a href="/about">О марке</a><a href="/delivery">Доставка</a><a href="/catalog#catalog-search">Поиск</a></nav></details></div>
</div></header>
<main id="main"><?php if (!empty($v['notice'])): ?><div role="status" class="alert notice"><?= fd_e($v['notice']) ?></div><?php endif; if (!empty($v['error'])): ?><div role="alert" class="alert error"><?= fd_e($v['error']) ?></div><?php endif;
    switch ($page) {
        case 'home': fd_home($v);break;
        case 'catalog': fd_catalog($v);break;
        case 'product': fd_product($v);break;
        case 'cart': fd_cart($v);break;
        case 'checkout': fd_checkout($v);break;
        case 'order': fd_order($v);break;
        case 'about': case 'delivery': fd_info($page);break;
        default: $status=(int)($v['status']??500); ?><section class="wrap shop-section error-screen"><p class="eyebrow red">Магазин · <?= $status ?></p><h1><?= $status===503?'Магазин временно закрыт':($status===404?'Страница не найдена':'Не удалось продолжить') ?></h1><p class="page-lead"><?= fd_e($v['message']??'Повторите попытку позже.') ?></p><a class="button primary" href="<?= $status===503?'/':'/catalog' ?>"><?= $status===503?'Проверить доступность':'Вернуться в каталог' ?> <span aria-hidden="true">→</span></a></section><?php
    } ?></main>
<footer class="footer"><div class="wrap footer-inner"><a class="brand" href="/" aria-label="Форма дня — главная"><?php fd_wordmark(); ?></a><nav aria-label="Внизу страницы"><a href="/catalog">Каталог</a><a href="/about">О марке</a><a href="/delivery">Доставка</a></nav><span>Санкт-Петербург<br>Учебный магазин</span></div></footer></body></html>
<?php }

