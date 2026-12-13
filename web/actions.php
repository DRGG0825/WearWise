<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/order_number.php';

function go(string $path): never
{
    header('Location: ' . $path);
    exit;
}

$action = $_POST['action'] ?? '';
$return = $_POST['return'] ?? 'index.php';

if ($action === 'login') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $user = authenticate_user($email, $password);

    if (!$user) {
        go('login.php?error=1');
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user'] = $user;
    refresh_user_collections();

    go('index.php');
}

if ($action === 'register') {
    $first = trim((string) ($_POST['first_name'] ?? ''));
    $last = trim((string) ($_POST['last_name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $birthdayDate = trim((string) ($_POST['birthday_date'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    $dateParts = explode('-', $birthdayDate);
    $validBirthday = count($dateParts) === 3
        && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $birthdayDate)
        && checkdate((int) $dateParts[1], (int) $dateParts[2], (int) $dateParts[0])
        && $birthdayDate <= (new DateTimeImmutable('today', new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d');
    if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || !$validBirthday) {
        go('register.php?error=1');
    }

    if ($password !== $confirmPassword) {
        go('register.php?error=password');
    }

    $user = create_database_user([
        'name' => trim($first . ' ' . $last),
        'first_name' => $first,
        'email' => $email,
        'joined_on' => date('Y-m-d'),
        'birthday_mmdd' => substr($birthdayDate, 5),
        'phone' => '',
        'address' => '',
        'styles' => [],
        'fit' => 'Regular',
        'colours' => [],
    ], $password);

    if (!$user) {
        go('register.php?error=duplicate');
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user'] = $user;
    refresh_user_collections();

    go('onboarding.php');
}

if ($action === 'save_onboarding' || $action === 'save_preferences') {
    $styles = $_POST['styles'] ?? [];
    $savedStyles = $_SESSION['user']['styles'] ?? [];
    $db = database_connection();
    $activeStyles = $db ? $db->query("SELECT name FROM preference_options WHERE option_type='style' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN) : [];
    $selectedStyles = array_values(array_unique(array_intersect(array_filter((array) $styles, 'is_string'), $activeStyles)));
    if ($action === 'save_onboarding' && count($selectedStyles) < 3) {
        $_SESSION['onboarding_selection'] = $selectedStyles;
        go('onboarding.php?error=styles');
    }
    unset($_SESSION['onboarding_selection']);
    $inactiveStyles = array_diff($savedStyles, $activeStyles);
    $_SESSION['user']['styles'] = array_values(array_unique(array_merge($selectedStyles, $inactiveStyles)));
    $_SESSION['user']['fit'] = (string) ($_POST['fit'] ?? $_SESSION['user']['fit']);
    if ($action === 'save_preferences') {
        $savedColours = $_SESSION['user']['colours'] ?? [];
        $activeColours = $db ? $db->query("SELECT name FROM preference_options WHERE option_type='colour' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN) : [];
        $inactiveColours = array_diff($savedColours, $activeColours);
        $_SESSION['user']['colours'] = array_values(array_unique(array_merge(array_values(array_intersect((array)($_POST['colours'] ?? []), $activeColours)), $inactiveColours)));
    }
    persist_user_to_database($_SESSION['user']);

    go($action === 'save_onboarding' ? 'index.php' : 'preferences.php?updated=1');
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    go('login.php?logged_out=1');
}

if ($action === 'toggle_wishlist') {
    $id = (int) ($_POST['id'] ?? 0);
    $database = database_connection();
    if (!$database || !user_is_signed_in() || !product_by_id($id)) go('login.php');
    if (wishlist_has($id)) {
        $statement = $database->prepare('DELETE FROM wishlist_items WHERE user_id = :user_id AND product_id = :product_id');
    } else {
        $statement = $database->prepare('INSERT IGNORE INTO wishlist_items (user_id, product_id) VALUES (:user_id, :product_id)');
    }
    $statement->execute(['user_id' => $_SESSION['user']['id'], 'product_id' => $id]);
    refresh_user_collections();

    $isAsync = ($_POST['async'] ?? '') === '1'
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

    if ($isAsync) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['id' => $id, 'saved' => wishlist_has($id)]);
        exit;
    }

    go($return);
}

if ($action === 'add_cart') {
    $id = (int) ($_POST['id'] ?? 0);
    $product = product_by_id($id);
    $added = false;

    if ($product && product_is_active($product) && user_is_signed_in() && ($database = database_connection())) {
        $size = (string) ($_POST['size'] ?? $product['sizes'][0]);
        $colour = (string) ($_POST['colour'] ?? $product['colour']);
        $sku = sku_for_selection($id, $colour, $size);
        $inCart = 0;
        foreach ($_SESSION['cart'] ?? [] as $line) if ((int) $line['sku_id'] === (int) ($sku['sku_id'] ?? 0)) $inCart += (int) $line['quantity'];
        if ($sku && (int) $sku['stock_quantity'] > $inCart) {
            $statement = $database->prepare(
                'INSERT INTO cart_items (user_id, sku_id, selected_size, quantity)
                 VALUES (:user_id, :sku_id, :selected_size, 1)
                 ON DUPLICATE KEY UPDATE quantity = quantity + 1, updated_at = CURRENT_TIMESTAMP'
            );
            $statement->execute(['user_id' => $_SESSION['user']['id'], 'sku_id' => $sku['sku_id'], 'selected_size' => $size]);
            refresh_user_collections();
            $added = true;
        }
    }

    $isAsync = ($_POST['async'] ?? '') === '1'
        || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

    if ($isAsync) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'added' => $added,
            'message' => $added ? '' : 'This colour and size is out of stock or the selected quantity is unavailable.',
            'cart_count' => cart_count(),
        ]);
        exit;
    }

    if (!$added) go('cart.php?error=stock');
    $_SESSION['bag_notice'] = cart_count();
    go($return);
}

if ($action === 'remove_cart') {
    $key = (string) ($_POST['key'] ?? '');
    $database = database_connection();
    if ($database && user_is_signed_in() && ctype_digit($key)) {
        $statement = $database->prepare('DELETE FROM cart_items WHERE cart_item_id = :cart_id AND user_id = :user_id');
        $statement->execute(['cart_id' => $key, 'user_id' => $_SESSION['user']['id']]);
        refresh_user_collections();
    }
    go('cart.php');
}

if ($action === 'update_cart') {
    $key = (string) ($_POST['key'] ?? '');
    $change = (int) ($_POST['change'] ?? 0);
    $database = database_connection();
    if ($database && user_is_signed_in() && ctype_digit($key)) {
        if ($change < 0) {
            $statement = $database->prepare('UPDATE cart_items SET quantity = quantity - 1 WHERE cart_item_id = :cart_id AND user_id = :user_id AND quantity > 1');
            $statement->execute(['cart_id' => $key, 'user_id' => $_SESSION['user']['id']]);
            if ($statement->rowCount() === 0) {
                $remove = $database->prepare('DELETE FROM cart_items WHERE cart_item_id = :cart_id AND user_id = :user_id');
                $remove->execute(['cart_id' => $key, 'user_id' => $_SESSION['user']['id']]);
            }
        } elseif ($change > 0) {
            $statement = $database->prepare('UPDATE cart_items SET quantity = quantity + 1 WHERE cart_item_id = :cart_id AND user_id = :user_id');
            $statement->execute(['cart_id' => $key, 'user_id' => $_SESSION['user']['id']]);
        }
        refresh_user_collections();
    }

    go('cart.php');
}

if ($action === 'update_profile') {
    foreach (['name', 'first_name', 'email', 'phone', 'address'] as $field) {
        if (isset($_POST[$field])) {
            $_SESSION['user'][$field] = trim((string) $_POST[$field]);
        }
    }

    persist_user_to_database($_SESSION['user']);
    go('profile.php?updated=1');
}

if ($action === 'save_address' || $action === 'default_address') {
    require_signed_in();
    $db = database_connection();
    if (!$db) go('addresses.php?error=1');
    $addressId = (int) ($_POST['address_id'] ?? 0);
    $userId = (int) $_SESSION['user_id'];
    $name = trim((string) ($_POST['contact_name'] ?? ''));
    $phoneNumber = trim((string) ($_POST['phone_number'] ?? ''));
    $phone = '+60' . $phoneNumber;
    $line = trim((string) ($_POST['address_line'] ?? ''));
    $unit = trim((string) ($_POST['unit_number'] ?? ''));
    $line2 = trim((string) ($_POST['address_line_2'] ?? ''));
    $city = trim((string) ($_POST['city'] ?? ''));
    $postcode = trim((string) ($_POST['postcode'] ?? ''));
    $state = trim((string) ($_POST['state'] ?? ''));
    if ($action === 'save_address' && ($name === '' || $line === '' || $city === '' || mb_strlen($name) > 150 || mb_strlen($unit) > 100 || mb_strlen($line) > 255 || mb_strlen($line2) > 255 || mb_strlen($city) > 100 || !preg_match('/^[0-9]{9,10}$/D', $phoneNumber) || !preg_match('/^[0-9]{5}$/D', $postcode) || !in_array($state, malaysia_states(), true))) go('addresses.php?error=1' . ($addressId ? '&edit=' . $addressId : ''));
    try {
        $db->beginTransaction();
        $lock = $db->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE');
        $lock->execute([$userId]);
        $existing = null;
        if ($addressId) {
            $find = $db->prepare('SELECT * FROM user_addresses WHERE address_id = ? AND user_id = ?');
            $find->execute([$addressId, $userId]);
            $existing = $find->fetch();
            if (!$existing) throw new RuntimeException('Address not found');
        } elseif ($action === 'default_address') throw new RuntimeException('Address not found');
        $count = $db->prepare('SELECT COUNT(*) FROM user_addresses WHERE user_id = ?');
        $count->execute([$userId]);
        $makeDefault = $action === 'default_address' || isset($_POST['is_default']) || (int) $count->fetchColumn() === 0 || !empty($existing['is_default']);
        if ($makeDefault) {
            $clear = $db->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?');
            $clear->execute([$userId]);
        }
        if ($action === 'default_address') {
            $save = $db->prepare('UPDATE user_addresses SET is_default = 1 WHERE address_id = ? AND user_id = ?');
            $save->execute([$addressId, $userId]);
        } elseif ($existing) {
            $save = $db->prepare('UPDATE user_addresses SET contact_name=?, phone=?, unit_number=?, address_line=?, address_line_2=?, city=?, postcode=?, state=?, is_default=? WHERE address_id=? AND user_id=?');
            $save->execute([$name, $phone, $unit, $line, $line2, $city, $postcode, $state, (int) $makeDefault, $addressId, $userId]);
        } else {
            $save = $db->prepare('INSERT INTO user_addresses (user_id, contact_name, phone, unit_number, address_line, address_line_2, city, postcode, state, is_default) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $save->execute([$userId, $name, $phone, $unit, $line, $line2, $city, $postcode, $state, (int) $makeDefault]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Address save failed: ' . $error->getMessage());
        go('addresses.php?error=1');
    }
    go('addresses.php?saved=1');
}

if (in_array($action, ['save_simulated_card', 'delete_simulated_card'], true)) {
    if (!user_is_signed_in() || !($db = database_connection())) go('login.php');
    if (!hash_equals((string)($_SESSION['payment_csrf'] ?? ''), (string)($_POST['csrf'] ?? '')) || empty($_SESSION['payment_csrf'])) go('payment-cards.php?error=invalid');
    $userId = (int)$_SESSION['user_id'];
    if ($action === 'delete_simulated_card') {
        $delete = $db->prepare('DELETE FROM simulated_payment_cards WHERE card_id=? AND user_id=?');
        $delete->execute([(int)($_POST['card_id'] ?? 0), $userId]);
        go('payment-cards.php?deleted=1');
    }
    $name = trim((string)($_POST['cardholder_name'] ?? ''));
    $bank = (string)($_POST['bank_name'] ?? '');
    $lastFour = (string)($_POST['last_four'] ?? '');
    $banks = ['Maybank', 'CIMB Bank', 'Public Bank', 'RHB Bank', 'Hong Leong Bank'];
    if ($name === '' || mb_strlen($name) > 150 || !in_array($bank, $banks, true) || !preg_match('/^[0-9]{4}$/D', $lastFour)) go('payment-cards.php?error=invalid');
    try {
        $db->beginTransaction();
        $lock = $db->prepare('SELECT user_id FROM users WHERE user_id=? FOR UPDATE');
        $lock->execute([$userId]);
        if (!$lock->fetchColumn()) throw new RuntimeException('User not found');
        $count = $db->prepare('SELECT COUNT(*) FROM simulated_payment_cards WHERE user_id=?');
        $count->execute([$userId]);
        if ((int)$count->fetchColumn() >= 2) { $db->rollBack(); go('payment-cards.php?error=limit'); }
        $save = $db->prepare('INSERT INTO simulated_payment_cards (user_id,cardholder_name,bank_name,last_four) VALUES (?,?,?,?)');
        $save->execute([$userId,$name,$bank,$lastFour]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('Simulated card save: '.$error->getMessage());
        go('payment-cards.php?error=save');
    }
    go('payment-cards.php?saved=1');
}

if ($action === 'place_order') {
    if (cart_count() === 0) {
        go('cart.php');
    }

    $database = database_connection();
    if (!$database || !user_is_signed_in()) go('login.php');
    $deliveryMethod = (string) ($_POST['delivery'] ?? 'standard');
    if (!in_array($deliveryMethod, ['standard', 'express'], true)) go('checkout.php');
    $paymentMethod = (string)($_POST['payment'] ?? '');
    if (!in_array($paymentMethod, ['card', 'cash_on_delivery'], true)) go('checkout.php?payment_error=1');
    if ($paymentMethod === 'card') {
        $card = $database->prepare('SELECT card_id FROM simulated_payment_cards WHERE card_id=? AND user_id=?');
        $card->execute([(int)($_POST['card_id'] ?? 0), (int)$_SESSION['user_id']]);
        if (!$card->fetchColumn()) go('checkout.php?payment_error=1');
    }
    $addressId = (int) ($_POST['address_id'] ?? 0);
    $addressQuery = $database->prepare('SELECT contact_name, phone, unit_number, address_line, address_line_2, city, postcode, state FROM user_addresses WHERE address_id = ? AND user_id = ?');
    $addressQuery->execute([$addressId, $_SESSION['user_id']]);
    $shippingAddress = $addressQuery->fetch();
    if (!$shippingAddress) go('checkout.php?address_required=1');
    try {
        $lines = cart_lines();
        foreach ($lines as $line) if (!product_is_active($line['product'])) throw new RuntimeException('insufficient_stock');
        $database->beginTransaction();
        $productIds = array_values(array_unique(array_map(static fn($line) => (int) $line['id'], $lines)));
        sort($productIds, SORT_NUMERIC);
        $activeCheck = $database->prepare('SELECT is_active, colours_json FROM product_details WHERE product_id = ? FOR UPDATE');
        $saleColours = [];
        foreach ($productIds as $productId) {
            $activeCheck->execute([$productId]);
            $details = $activeCheck->fetch();
            $colours = $details ? json_decode($details['colours_json'], true) : null;
            if (!$details || (int) $details['is_active'] !== 1 || !is_array($colours)) throw new RuntimeException('insufficient_stock');
            $saleColours[$productId] = $colours;
        }
        foreach ($lines as $line) if (!in_array($line['colour'], $saleColours[(int) $line['id']], true)) throw new RuntimeException('insufficient_stock');
        deduct_order_stock($database, $lines);
        $number = allocate_order_number($database);
        $order = $database->prepare('INSERT INTO orders (order_number, user_id, total_amount, order_status, delivery_method, delivery_fee, shipping_address_json, payment_method) VALUES (:number, :user_id, :total, "Processing", :method, :fee, :address, :payment)');
        $order->execute(['number' => $number, 'user_id' => $_SESSION['user']['id'], 'total' => cart_total($deliveryMethod), 'method' => $deliveryMethod, 'fee' => delivery_fee($deliveryMethod), 'address' => json_encode($shippingAddress, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'payment' => $paymentMethod]);
        $orderId = (int) $database->lastInsertId();
        $item = $database->prepare('INSERT INTO order_items (order_id, sku_id, quantity, unit_price, subtotal) VALUES (:order_id, :sku_id, :quantity, :unit_price, :subtotal)');
        foreach ($lines as $line) {
            $unitPrice = (float) $line['unit_price'];
            $item->execute(['order_id' => $orderId, 'sku_id' => $line['sku_id'], 'quantity' => $line['quantity'], 'unit_price' => $unitPrice, 'subtotal' => $unitPrice * $line['quantity']]);
        }
        $clear = $database->prepare('DELETE FROM cart_items WHERE user_id = :user_id');
        $clear->execute(['user_id' => $_SESSION['user']['id']]);
        $database->commit();
        $_SESSION['last_order'] = $number;
        refresh_user_collections();
    } catch (Throwable $error) {
        if ($database->inTransaction()) $database->rollBack();
        error_log('Checkout: ' . $error->getMessage());
        go($error->getMessage() === 'insufficient_stock' ? 'cart.php?error=stock' : 'cart.php?error=checkout');
    }

    go('success.php');
}

if ($action === 'rate_order_item') {
    $orderItemId = (int) ($_POST['order_item_id'] ?? 0);
    $rating = (int) ($_POST['rating'] ?? 0);
    $database = database_connection();
    if ($database && user_is_signed_in() && $rating >= 1 && $rating <= 5) {
        $item = $database->prepare(
            'SELECT oi.order_item_id, sku.product_id FROM order_items oi
             INNER JOIN orders o ON o.order_id = oi.order_id
             INNER JOIN stock_keeping_unit sku ON sku.sku_id = oi.sku_id
             WHERE oi.order_item_id = :order_item_id AND o.user_id = :user_id AND o.order_status = "Delivered"'
        );
        $item->execute(['order_item_id' => $orderItemId, 'user_id' => $_SESSION['user']['id']]);
        if ($row = $item->fetch()) {
            $alreadyRated = $database->prepare('SELECT 1 FROM product_ratings WHERE user_id = :user_id AND order_item_id = :order_item_id');
            $alreadyRated->execute(['user_id' => $_SESSION['user']['id'], 'order_item_id' => $orderItemId]);

            if ($alreadyRated->fetchColumn()) {
                go($return);
            }

            $save = $database->prepare(
                'INSERT INTO product_ratings (user_id, order_item_id, product_id, rating)
                 VALUES (:user_id, :order_item_id, :product_id, :rating)'
            );
            $save->execute(['user_id' => $_SESSION['user']['id'], 'order_item_id' => $orderItemId, 'product_id' => $row['product_id'], 'rating' => $rating]);
            $_SESSION['rating_notice'] = ['order_item_id' => $orderItemId, 'rating' => $rating];
        }
    }
    go($return);
}

go($return);
