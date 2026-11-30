<?php

require_once 'config/bootstrap.php';

if (!empty($_SESSION['user'])) {

    if ($_SESSION['user']['role'] === 'admin') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: customer/dashboard.php');
    }

} else {

    header('Location: login.php');

}

exit;

?>
