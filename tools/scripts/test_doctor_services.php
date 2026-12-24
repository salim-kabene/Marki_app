<?php

declare(strict_types=1);

/**
 * Test du repository avec tables TEMPORAIRES isolées à la connexion.
 * Aucun patient, cabinet, médecin ou service réel n'est créé/modifié.
 * Prérequis: PDO MySQL, mbstring, permission CREATE TEMPORARY TABLES.
 * Lancer uniquement sur une installation locale de développement.
 */
require_once __DIR__ . '/../../app/repositories/DoctorServiceRepository.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (($argv[1] ?? '') !== '--local-test') {
    fwrite(STDERR, "Usage : php tools/scripts/test_doctor_services.php --local-test\n");
    exit(2);
}

$pdo = db();
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
    throw new RuntimeException('Ce test requiert MySQL/MariaDB.');
}

$pdo->exec('CREATE TEMPORARY TABLE doctor_profiles (
    id BIGINT UNSIGNED PRIMARY KEY, clinic_id BIGINT UNSIGNED NOT NULL, is_active TINYINT NOT NULL
) ENGINE=InnoDB');
$pdo->exec('CREATE TEMPORARY TABLE doctor_services (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, doctor_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL, description VARCHAR(500), registration_mode VARCHAR(20) NOT NULL,
    duration_minutes SMALLINT UNSIGNED, daily_limit SMALLINT UNSIGNED, is_public TINYINT NOT NULL,
    is_active TINYINT NOT NULL DEFAULT 1, updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (doctor_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
$pdo->exec('CREATE TEMPORARY TABLE activity_logs (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT, clinic_id BIGINT UNSIGNED NOT NULL,
    actor_user_id BIGINT UNSIGNED, action VARCHAR(100), entity_type VARCHAR(50),
    entity_id BIGINT UNSIGNED, metadata_json LONGTEXT, created_at DATETIME
) ENGINE=InnoDB');
$pdo->exec('INSERT INTO doctor_profiles VALUES (101,1,1),(102,1,1),(201,2,1)');
$repo = new DoctorServiceRepository($pdo);
$checks = 0;

function expect(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('ÉCHEC : ' . $label);
    }
    $checks++;
    echo "OK : {$label}\n";
}
function expectFailure(callable $callback, string $class, string $label): void
{
    try {
        $callback();
    } catch (Throwable $error) {
        expect($error instanceof $class, $label);
        return;
    }
    throw new RuntimeException('ÉCHEC (exception attendue) : ' . $label);
}

$input = [
    'id' => null, 'name' => 'Consultation fictive', 'description' => 'Test',
    'registration_mode' => 'walk_in', 'duration_minutes' => 15,
    'daily_limit' => null, 'is_public' => true,
];
$repo->save(1, 101, 1, $input);
$rows = $repo->listForDoctor(1, 101);
expect(count($rows) === 1 && $rows[0]['is_active'] === true, 'création');
$id = $rows[0]['id'];
expect($repo->listForDoctor(1, 102) === [], 'isolation entre médecins');
expect($repo->listForDoctor(2, 101) === [], 'isolation entre cabinets');
expectFailure(fn() => $repo->save(2, 101, 1, $input), DomainException::class, 'création interdite hors cabinet');
expectFailure(fn() => $repo->save(1, 102, 1, array_replace($input, ['id' => $id])), DomainException::class, 'modification interdite hors médecin');
expectFailure(fn() => $repo->setActive(1, 102, 1, ['id' => $id, 'is_active' => false]), DomainException::class, 'désactivation interdite hors médecin');
expectFailure(fn() => $repo->save(1, 101, 1, $input), InvalidArgumentException::class, 'doublon refusé');
expectFailure(fn() => $repo->save(1, 101, 1, array_replace($input, ['name' => ''])), InvalidArgumentException::class, 'nom obligatoire');
expectFailure(fn() => $repo->save(1, 101, 1, array_replace($input, ['registration_mode' => 'appointment', 'duration_minutes' => null])), InvalidArgumentException::class, 'durée requise pour rendez-vous');
expectFailure(fn() => $repo->save(1, 101, 1, array_replace($input, ['daily_limit' => 1001])), InvalidArgumentException::class, 'limite invalide refusée');
$repo->save(1, 101, 1, array_replace($input, ['id' => $id, 'registration_mode' => 'hybrid', 'name' => 'Contrôle fictif']));
expect($repo->listForDoctor(1, 101)[0]['registration_mode'] === 'hybrid', 'modification');
$repo->setActive(1, 101, 1, ['id' => $id, 'is_active' => false]);
expect($repo->listForDoctor(1, 101)[0]['is_active'] === false, 'désactivation sans suppression');
$repo->setActive(1, 101, 1, ['id' => $id, 'is_active' => true]);
expect($repo->listForDoctor(1, 101)[0]['is_active'] === true, 'réactivation');
expect((int) $pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn() === 4, 'audit des quatre mutations valides');
echo "{$checks} vérifications réussies. Les tables temporaires disparaissent à la fermeture de la connexion.\n";
