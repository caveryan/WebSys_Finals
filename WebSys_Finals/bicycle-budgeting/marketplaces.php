<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
set_flash('info', 'Marketplace has been replaced by Build Purchases. Choose one of your build plans to track parts you have bought.');
redirect('expenses.php');
