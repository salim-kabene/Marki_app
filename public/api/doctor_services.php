<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    $context = require __DIR__ . '/../../app/bootstrap.php';
    require_once __DIR__ . '/../../app/repositories/DoctorServiceRepository.php';

    // Défense en profondeur : vérification locale même si la règle globale change.
    Auth::requireCapability($context, 'settings.manage_doctor');
    $doctorId = (int) $context['doctor_id'];
    $clinicId = (int) $context['clinic_id'];
    $actorId = (int) $context['user_id'];
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['GET', 'POST'], true)) {
        Auth::jsonError(405, 'Méthode non autorisée.');
    }

    $input = $method === 'POST'
        ? json_decode((string) file_get_contents('php://input'), true)
        : $_GET;
    if (!is_array($input)) {
        Auth::jsonError(400, 'Requête invalide.');
    }

    // Ce champ n'accorde aucun droit : il détecte uniquement un changement
    // de médecin dans un autre onglet après le chargement de l'écran.
    $expected = $input['expected_doctor_id'] ?? null;
    if ((!is_int($expected) && !is_string($expected)) || (string) $expected !== (string) $doctorId) {
        Auth::jsonError(409, 'Le médecin actif a changé. Rechargez les paramètres.');
    }

    $repository = new DoctorServiceRepository();
    if ($method === 'POST') {
        $action = $input['action'] ?? null;
        if ($action === 'save') {
            $repository->save($clinicId, $doctorId, $actorId, $input);
        } elseif ($action === 'set_active') {
            $repository->setActive($clinicId, $doctorId, $actorId, $input);
        } else {
            Auth::jsonError(422, 'Action invalide.');
        }
    }

    echo json_encode([
        'ok' => true,
        'data' => ['doctor_id' => $doctorId, 'services' => $repository->listForDoctor($clinicId, $doctorId)],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $error) {
    Auth::jsonError(422, $error->getMessage());
} catch (DomainException $error) {
    Auth::jsonError(404, $error->getMessage());
} catch (Throwable $error) {
    // Ne pas divulguer le SQL, les paramètres ni les traces au navigateur.
    error_log('MARKII doctor_services: ' . get_class($error));
    Auth::jsonError(500, 'Impossible de gérer les prestations. Vérifiez que la migration SQL est appliquée.');
}
