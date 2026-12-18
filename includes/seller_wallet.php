<?php
require_once __DIR__.'/account_service.php';

function seller_save_bank(PDO $pdo, int $uid, array $input): void {
    account_require_seller($pdo,$uid);
    $bank=account_text($input['bank_name']??'',100);
    $number=account_text($input['account_number']??'',34);
    $holder=mb_strtoupper(account_text($input['account_holder']??'',100));
    if (mb_strlen($bank)<2 || mb_strlen($holder)<2 || !preg_match('/^[0-9]{6,34}$/D',$number) || preg_match('/[<>\r\n]/u',$bank.$holder)) {
        throw new RuntimeException('Nhập ngân hàng, số tài khoản 6–34 chữ số và tên chủ tài khoản hợp lệ.');
    }
    $pdo->prepare('INSERT INTO seller_bank_accounts(user_id,bank_name,account_number,account_holder) VALUES (?,?,?,?)
        ON DUPLICATE KEY UPDATE bank_name=VALUES(bank_name),account_number=VALUES(account_number),account_holder=VALUES(account_holder)')
        ->execute([$uid,$bank,$number,$holder]);
}

function seller_request_payout(PDO $pdo, int $uid, int $saleId): void {
    account_require_seller($pdo,$uid);
    $query=$pdo->prepare('SELECT order_id FROM resale_sales WHERE id=?');
    $query->execute([$saleId]);
    $orderId=$query->fetchColumn();
    if (!$orderId) throw new RuntimeException('Khoản tiền không tồn tại.');
    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$uid]);
        account_require_seller($pdo,$uid);
        $query=$pdo->prepare('SELECT status,payment_status FROM orders WHERE id=? FOR UPDATE');
        $query->execute([$orderId]);$order=$query->fetch();
        $query=$pdo->prepare('SELECT s.paid_out_at,l.seller_id FROM resale_sales s JOIN resale_listings l ON l.id=s.listing_id WHERE s.id=? FOR UPDATE');
        $query->execute([$saleId]);$sale=$query->fetch();
        if (!$sale || (int)$sale['seller_id']!==$uid || $sale['paid_out_at'] || $order['status']!=='completed' || $order['payment_status']!=='paid') {
            throw new RuntimeException('Chỉ yêu cầu thanh toán cho món của bạn sau khi đơn hoàn tất và đã thu đủ tiền.');
        }
        $query=$pdo->prepare('SELECT * FROM seller_bank_accounts WHERE user_id=? FOR UPDATE');
        $query->execute([$uid]);$bank=$query->fetch();
        if (!$bank) throw new RuntimeException('Lưu tài khoản ngân hàng nhận tiền trước khi yêu cầu thanh toán.');
        // Freeze the destination used for this request so later profile edits cannot redirect it.
        $pdo->prepare('INSERT INTO seller_payout_requests(sale_id,seller_id,bank_name,account_number,account_holder) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE sale_id=sale_id')
            ->execute([$saleId,$uid,$bank['bank_name'],$bank['account_number'],$bank['account_holder']]);
        $pdo->commit();
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
