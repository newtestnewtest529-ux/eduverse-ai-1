<?php

namespace App\Services;

use DomainException;
use RuntimeException;

final class LibraryCatalog
{
    public function update(array $identity, int $id, array $input): array
    {
        if (!LibraryAccess::manage($identity)) throw new DomainException('Library staff required.', 403);
        $db = db_connect();
        if (!$db->transBegin()) throw new RuntimeException('The book could not be saved.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray()) throw new DomainException('Workspace unavailable.', 403);
            $book = $db->query('SELECT revision FROM library_books WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $id])->getRowArray();
            if (!$book) throw new DomainException('Book not found.', 404);
            if ((int) $input['revision'] !== (int) $book['revision']) throw new DomainException('This book was updated. Reload the catalog before saving.', 409);
            $revision = (int) $book['revision'] + 1;
            $fields = array_intersect_key($input, array_flip(['title', 'author', 'isbn', 'category']));
            if (!$db->table('library_books')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])->update($fields + ['revision' => $revision])
                || !$db->table('audit_logs')->insert(['tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'],
                    'entity_type' => 'library_book', 'entity_id' => $id, 'action' => 'library.book_updated',
                    'metadata' => json_encode(['fields' => array_keys($fields), 'revision' => $revision], JSON_THROW_ON_ERROR),
                    'created_at' => gmdate('Y-m-d H:i:s')])) throw new RuntimeException('The book could not be saved.');
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('The book could not be saved.');
            return ['id' => $id, 'revision' => $revision, 'updated' => true];
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
