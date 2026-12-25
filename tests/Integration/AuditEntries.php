<?php

namespace Kirjuri\Tests\Integration;

use PDO;

/** The test installation's audit log as a test reads it: the index, entries opened with the installation's key, and the case log lines that link to them. */
trait AuditEntries
{
    private function auditKey(): ?string
    {
        return kirjuri_audit_key_string($this->server->dir . '/conf/audit_credentials.php');
    }

    /** The newest $count rows of the index, oldest first. */
    private function newestRows(int $count): array
    {
        return array_reverse($this->server->pdo()->query('SELECT * FROM audit_chain ORDER BY entry DESC LIMIT ' . $count)->fetchAll(PDO::FETCH_ASSOC));
    }

    /** The number of the newest entry, or 0. Read before a change, it says which rows the change wrote: rowsAfter(). */
    private function newestEntry(): int
    {
        return (int) $this->server->pdo()->query('SELECT COALESCE(MAX(entry), 0) FROM audit_chain')->fetchColumn();
    }

    /** The rows of the entries after entry $after, oldest first. */
    private function rowsAfter(int $after): array
    {
        $query = $this->server->pdo()->prepare('SELECT * FROM audit_chain WHERE entry > :after ORDER BY entry');
        $query->execute(array(':after' => $after));
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    private function chainLength(): int
    {
        return (int) $this->server->pdo()->query('SELECT COUNT(*) FROM audit_chain')->fetchColumn();
    }

    private function entryFiles(): int
    {
        return count(glob($this->server->dir . '/logs/audit/*/*.log'));
    }

    /** The entry of an index row, opened: kirjuri_audit_open_entry()'s result, with the payload under "payload". */
    private function open(array $row): array
    {
        $path = kirjuri_audit_entry_path($row['file'], $this->server->dir . '/logs/audit');
        return kirjuri_audit_open_entry(file_get_contents($path), $row['file'], $this->auditKey());
    }

    /** The opened payload of an index row; fails the test when it does not open with the installation's key. */
    private function payload(array $row): array
    {
        $payload = $this->open($row)['payload'];
        $this->assertIsArray($payload, 'Entry ' . $row['entry'] . ' opens with the installation\'s key.');
        return $payload;
    }

    /** The description of the case log line that links to audit entry $stamp. */
    private function caseLogDescription(int $caseId, string $stamp): ?string
    {
        $log = $this->server->dir . '/logs/cases/uid' . $caseId . '/events.log';
        foreach (is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : array() as $line) {
            $fields = str_getcsv($line, ';', '"', '');
            if (($fields[6] ?? null) === $stamp) {
                return $fields[3];
            }
        }
        return null;
    }
}
