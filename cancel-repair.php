<?php

declare(strict_types=1);

use App\RepairRepository;

session_start();

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Methode nicht erlaubt.');
}

$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    !isset($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)
) {
    http_response_code(403);
    exit('Ungültige Anfrage.');
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id < 1) {
    http_response_code(400);
    exit('Ungültige Auftrags-ID.');
}

try {
    $pdo = getDatabaseConnection();

    $repository = new RepairRepository($pdo);

    $repair = $repository->findById($id);

    if ($repair === null) {
        http_response_code(404);
        exit('Auftrag nicht gefunden.');
    }

    if ($repair['archived_at'] !== null) {
        http_response_code(409);
        exit('Ein archivierter Auftrag kann nicht storniert werden.');
    }

    if ($repair['status'] === 'Storniert') {
        http_response_code(409);
        exit('Der Auftrag ist bereits storniert.');
    }

    $repository->changeStatus(
        $id,
        'Storniert',
        'Auftrag über die Auftragsübersicht storniert.'
    );

    header('Location: repairs.php?cancelled=1', true, 303);
    exit;

} catch (Throwable $exception) {

    error_log($exception->getMessage());

    http_response_code(500);
    exit('Der Auftrag konnte nicht storniert werden.');
}
