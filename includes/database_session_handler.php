<?php
declare(strict_types=1);

final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly int $timeoutSeconds
    ) {
        if ($timeoutSeconds < 1) {
            throw new InvalidArgumentException('Session timeout must be greater than zero.');
        }
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $statement = $this->pdo->prepare(
            'SELECT data
             FROM sessions
             WHERE id = :id AND last_activity >= :minimum_activity
             LIMIT 1'
        );
        $statement->execute([
            'id' => $id,
            'minimum_activity' => time() - $this->timeoutSeconds,
        ]);
        $data = $statement->fetchColumn();

        if (is_resource($data)) {
            $data = stream_get_contents($data);
        }

        return is_string($data) ? $data : '';
    }

    public function write(string $id, string $data): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO sessions (id, data, last_activity)
             VALUES (:id, :data, :last_activity)
             ON CONFLICT (id) DO UPDATE SET
                data = EXCLUDED.data,
                last_activity = EXCLUDED.last_activity'
        );
        $statement->bindValue(':id', $id, PDO::PARAM_STR);
        $statement->bindValue(':data', $data, PDO::PARAM_LOB);
        $statement->bindValue(':last_activity', time(), PDO::PARAM_INT);
        $statement->execute();

        return true;
    }

    public function destroy(string $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM sessions WHERE id = :id');
        $statement->execute(['id' => $id]);

        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM sessions WHERE last_activity < :minimum_activity'
        );
        $statement->execute(['minimum_activity' => time() - $max_lifetime]);

        return $statement->rowCount();
    }

    public function validateId(string $id): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1
             FROM sessions
             WHERE id = :id AND last_activity >= :minimum_activity
             LIMIT 1'
        );
        $statement->execute([
            'id' => $id,
            'minimum_activity' => time() - $this->timeoutSeconds,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE sessions
             SET last_activity = :last_activity
             WHERE id = :id AND last_activity >= :minimum_activity'
        );
        $now = time();
        $statement->execute([
            'last_activity' => $now,
            'id' => $id,
            'minimum_activity' => $now - $this->timeoutSeconds,
        ]);

        return $statement->rowCount() > 0 || $this->validateId($id);
    }
}
