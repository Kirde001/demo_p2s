<?php
declare(strict_types=1);

// Легковесная конечная точка для демонстрации php2shell.
//
// Эксплойту нужен предсказуемый layout кучи, поэтому точка не подключает
// магазин, SQLite и сессии витрины: один PHP-запрос, минимум выделений.
// На этой же точке работают recon и все стадии цепочки.
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo "OK\n";
