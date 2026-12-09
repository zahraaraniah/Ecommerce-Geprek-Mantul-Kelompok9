<?php
require_once __DIR__ . '/includes/bootstrap.php';
session_destroy();
redirect(BASE_URL . '/index.php');