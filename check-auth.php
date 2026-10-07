<?php
echo "HTTP_AUTHORIZATION: " . ($_SERVER['HTTP_AUTHORIZATION'] ?? 'NO EXISTE') . "\n";
echo "PHP_AUTH_USER: " . ($_SERVER['PHP_AUTH_USER'] ?? 'NO EXISTE') . "\n";
echo "PHP_AUTH_PW: " . ($_SERVER['PHP_AUTH_PW'] ?? 'NO EXISTE') . "\n";
