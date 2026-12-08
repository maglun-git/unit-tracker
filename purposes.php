<?php
// Adds or removes loan purposes. Called from the "Edit purposes…" window
// on the loan forms (js/loan-form.js). Answers with the new list as JSON.
// Removing a purpose only takes it out of the drop down: loans that already
// use it keep it.
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'])) {
    http_response_code(400);
    exit(json_encode(['error' => 'The page expired. Reload it and try again.']));
}

$name = trim(preg_replace('/\s+/', ' ', $_POST['name'] ?? ''));
$error = null;
if (($_POST['action'] ?? '') === 'add') {
    if ($name === '' || mb_strlen($name) > 50 || $name === '__edit__') {
        $error = 'Write a name of 1 to 50 characters.';
    } elseif (in_array(mb_strtolower($name), array_map('mb_strtolower', loan_purposes()), true)) {
        $error = '"' . $name . '" is already in the list.';
    } else {
        $next = (int)q('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM loan_purposes')->fetchColumn();
        q('INSERT INTO loan_purposes (name, sort_order) VALUES (?, ?)', [$name, $next]);
    }
} elseif (($_POST['action'] ?? '') === 'remove') {
    if (count(loan_purposes()) <= 1) {
        $error = 'Keep at least one purpose.';
    } else {
        q('DELETE FROM loan_purposes WHERE name = ?', [$name]);
    }
}
echo json_encode(['purposes' => loan_purposes(), 'error' => $error]);
