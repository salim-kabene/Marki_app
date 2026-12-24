<?php

declare(strict_types=1);

require_once __DIR__ . '/../db.php';

/**
 * Catalogue autonome. Le cabinet est déduit du médecin autorisé par Auth.
 * Ne jamais utiliser un clinic_id/doctor_id fourni par le client comme filtre d'accès.
 */
final class DoctorServiceRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? db();
    }

    public function listForDoctor(int $clinicId, int $doctorId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.id, s.name, s.description, s.registration_mode,
                    s.duration_minutes, s.daily_limit, s.is_public, s.is_active
             FROM doctor_services s
             INNER JOIN doctor_profiles d ON d.id = s.doctor_id
             WHERE d.clinic_id = :clinic_id AND d.id = :doctor_id AND d.is_active = 1
             ORDER BY s.is_active DESC, s.name ASC, s.id ASC'
        );
        $stmt->execute([':clinic_id' => $clinicId, ':doctor_id' => $doctorId]);

        return array_map(static function (array $row): array {
            $row['id'] = (int) $row['id'];
            $row['duration_minutes'] = $row['duration_minutes'] === null ? null : (int) $row['duration_minutes'];
            $row['daily_limit'] = $row['daily_limit'] === null ? null : (int) $row['daily_limit'];
            $row['is_public'] = (bool) $row['is_public'];
            $row['is_active'] = (bool) $row['is_active'];
            return $row;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function save(int $clinicId, int $doctorId, int $actorId, array $input): void
    {
        $id = self::integer($input['id'] ?? null, 1, PHP_INT_MAX, 'Identifiant');
        $name = self::text($input['name'] ?? null, 120, 'Le nom', true);
        $description = self::text($input['description'] ?? null, 500, 'La description');
        $mode = $input['registration_mode'] ?? null;
        if (!is_string($mode) || !in_array($mode, ['walk_in', 'appointment', 'hybrid', 'phone'], true)) {
            throw new InvalidArgumentException('Choisissez un mode d’inscription valide.');
        }
        $duration = self::integer($input['duration_minutes'] ?? null, 5, 480, 'La durée');
        $limit = self::integer($input['daily_limit'] ?? null, 1, 1000, 'La limite quotidienne');
        if (in_array($mode, ['appointment', 'hybrid'], true) && $duration === null) {
            throw new InvalidArgumentException('Indiquez une durée pour les rendez-vous (5 à 480 minutes).');
        }

        $public = self::boolean($input['is_public'] ?? null, 'Visibilité');
        $params = [
            ':doctor_id' => $doctorId,
            ':name' => $name,
            ':description' => $description,
            ':mode' => $mode,
            ':duration' => $duration,
            ':daily_limit' => $limit,
            ':is_public' => (int) $public,
        ];

        $this->pdo->beginTransaction();
        try {
            $this->lockDoctor($clinicId, $doctorId);
            if ($id === null) {
                $stmt = $this->pdo->prepare(
                    'INSERT INTO doctor_services
                     (doctor_id, name, description, registration_mode, duration_minutes, daily_limit, is_public)
                     VALUES (:doctor_id, :name, :description, :mode, :duration, :daily_limit, :is_public)'
                );
                $stmt->execute($params);
                $id = (int) $this->pdo->lastInsertId();
                $action = 'DOCTOR_SERVICE_CREATED';
            } else {
                $this->requireService($doctorId, $id);
                $stmt = $this->pdo->prepare(
                    'UPDATE doctor_services SET name = :name, description = :description,
                     registration_mode = :mode, duration_minutes = :duration,
                     daily_limit = :daily_limit, is_public = :is_public, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND doctor_id = :doctor_id'
                );
                $stmt->execute($params + [':id' => $id]);
                $action = 'DOCTOR_SERVICE_UPDATED';
            }
            $this->log($clinicId, $doctorId, $actorId, $id, $action);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Une prestation porte déjà ce nom chez ce médecin. Modifiez-la ou réactivez-la.');
            }
            throw $error;
        }
    }

    public function setActive(int $clinicId, int $doctorId, int $actorId, array $input): void
    {
        $id = self::integer($input['id'] ?? null, 1, PHP_INT_MAX, 'Identifiant');
        if ($id === null) {
            throw new InvalidArgumentException('Prestation invalide.');
        }
        $active = self::boolean($input['is_active'] ?? null, 'Statut');

        $this->pdo->beginTransaction();
        try {
            $this->lockDoctor($clinicId, $doctorId);
            $this->requireService($doctorId, $id);
            $stmt = $this->pdo->prepare(
                'UPDATE doctor_services SET is_active = :active, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND doctor_id = :doctor_id'
            );
            $stmt->execute([':active' => (int) $active, ':id' => $id, ':doctor_id' => $doctorId]);
            $this->log($clinicId, $doctorId, $actorId, $id, $active ? 'DOCTOR_SERVICE_ACTIVATED' : 'DOCTOR_SERVICE_DEACTIVATED');
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function lockDoctor(int $clinicId, int $doctorId): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM doctor_profiles
             WHERE clinic_id = :clinic_id AND id = :doctor_id AND is_active = 1 FOR UPDATE'
        );
        $stmt->execute([':clinic_id' => $clinicId, ':doctor_id' => $doctorId]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Médecin indisponible.');
        }
    }

    private function requireService(int $doctorId, int $serviceId): void
    {
        $stmt = $this->pdo->prepare('SELECT id FROM doctor_services WHERE id = :id AND doctor_id = :doctor_id');
        $stmt->execute([':id' => $serviceId, ':doctor_id' => $doctorId]);
        if (!$stmt->fetchColumn()) {
            throw new DomainException('Prestation introuvable.');
        }
    }

    private function log(int $clinicId, int $doctorId, int $actorId, int $id, string $action): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO activity_logs (clinic_id, actor_user_id, action, entity_type, entity_id, metadata_json, created_at)
             VALUES (:clinic_id, :actor_id, :action, 'doctor_service', :id, :metadata, CURRENT_TIMESTAMP)"
        );
        $stmt->execute([
            ':clinic_id' => $clinicId,
            ':actor_id' => $actorId,
            ':action' => $action,
            ':id' => $id,
            ':metadata' => json_encode(['doctor_id' => $doctorId], JSON_THROW_ON_ERROR),
        ]);
    }

    private static function text(mixed $value, int $max, string $label, bool $required = false): ?string
    {
        if ($value !== null && !is_string($value)) {
            throw new InvalidArgumentException($label . ' est invalide.');
        }
        $value = trim($value ?? '');
        if (($required && $value === '') || mb_strlen($value, 'UTF-8') > $max) {
            throw new InvalidArgumentException($label . ' doit contenir ' . ($required ? '1 à ' : 'au maximum ') . $max . ' caractères.');
        }
        return $value === '' ? null : $value;
    }

    private static function integer(mixed $value, int $min, int $max, string $label): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && (!is_string($value) || !ctype_digit($value))) {
            throw new InvalidArgumentException($label . ' doit être un nombre entier.');
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($number === false) {
            throw new InvalidArgumentException($label . ' est hors limites.');
        }
        return $number;
    }

    private static function boolean(mixed $value, string $label): bool
    {
        if (in_array($value, [true, 1, '1'], true)) {
            return true;
        }
        if (in_array($value, [false, 0, '0'], true)) {
            return false;
        }
        throw new InvalidArgumentException($label . ' invalide.');
    }
}
