<?php
declare(strict_types=1);

require_once __DIR__ . '/payadmit/integration.php';
?>


<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>PayAdmit Test Landing</title>
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f6f8fb;
            color: #1f2937;
        }
        .wrap {
            max-width: 620px;
            margin: 60px auto;
            padding: 24px;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(17, 24, 39, 0.08);
        }
        h1 { margin-top: 0; font-size: 26px; }
        p { line-height: 1.5; }
        .details {
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 12px;
            margin: 18px 0 22px;
        }
        button {
            border: 0;
            border-radius: 10px;
            padding: 14px 22px;
            background: #0f766e;
            color: #fff;
            font-size: 16px;
            cursor: pointer;
        }
        button:hover { background: #0d5f59; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>PayAdmit Test Payment</h1>
    <p>Click the button below to create a payment and continue to the payment page.</p>
    <div class="details">
        <strong>Amount:</strong> <?= htmlspecialchars(payadmit_amount_label(), ENT_QUOTES, 'UTF-8') ?>
    </div>
    <form action="<?= htmlspecialchars(payadmit_create_payment_path(), ENT_QUOTES, 'UTF-8') ?>" method="post">
        <?php payadmit_render_forward_query_inputs(); ?>
        <button type="submit">Pay Now</button>
    </form>
</div>
</body>
</html>
