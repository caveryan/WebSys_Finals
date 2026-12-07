<?php
header('Content-Type: text/plain; charset=utf-8');
$key = null;
if (function_exists('getenv')) $key = getenv('BUYWHERE_API_KEY');
echo (function_exists('getenv') && $key !== false && $key !== null && trim((string)$key) !== '') ? 'YES' : 'NO';
