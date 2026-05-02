<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';   // ✔ needed for log_action()

// Get bill ID
$bill_id = (int)($_GET['id'] ?? 0);

if ($bill_id <= 0) {
    header("Location: bills.php?error=Invalid+Bill+ID");
    exit;
}

try {
    $pdo->beginTransaction();

    // ---------------------------------------
    // Fetch bill before deleting (for logging)
    // ---------------------------------------
    $stmt = $pdo->prepare("SELECT bill_no, customer_name, total FROM bills WHERE id = ?");
    $stmt->execute([$bill_id]);
    $bill = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$bill) {
        $pdo->rollBack();
        header("Location: bills.php?error=Bill+not+found");
        exit;
    }

    // ---------------------------------------
    // Log BEFORE delete
    // ---------------------------------------
    log_action(
    $pdo,
    "delete_bill",
    "bill",
    $bill_id,
    [
        "bill_no"       => $bill['bill_no'],
        "customer_name" => $bill['customer_name'],
        "total"         => $bill['total']
    ]
);


    // ---------------------------------------
    // Delete bill items first
    // ---------------------------------------
    $delItems = $pdo->prepare("DELETE FROM bill_items WHERE bill_id = ?");
    $delItems->execute([$bill_id]);

    // ---------------------------------------
    // Delete bill
    // ---------------------------------------
    $delBill = $pdo->prepare("DELETE FROM bills WHERE id = ?");
    $delBill->execute([$bill_id]);

    $pdo->commit();

    header("Location: bills.php?success=Bill+Deleted");
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    header("Location: bills.php?error=" . urlencode($e->getMessage()));
    exit;
}
?>
