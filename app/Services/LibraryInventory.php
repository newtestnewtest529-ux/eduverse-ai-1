<?php
namespace App\Services;

use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;
use RuntimeException;

final class LibraryInventory
{
    public function update(array $identity, int $id, array $input): array
    {
        if (!LibraryAccess::manage($identity)) throw new DomainException('Library staff required.', 403);
        $db = db_connect();
        if (!$db->transBegin()) throw new RuntimeException('The copy could not be saved.');
        $committed = false;
        try {
            if (!$db->query("SELECT id FROM tenants WHERE id=? AND access_status='active' LOCK IN SHARE MODE", [$identity['tenant_id']])->getRowArray()) throw new DomainException('Workspace unavailable.', 403);
            $copy = $db->query('SELECT revision,status FROM library_copies WHERE tenant_id=? AND id=? FOR UPDATE', [$identity['tenant_id'], $id])->getRowArray();
            if (!$copy) throw new DomainException('Copy not found.', 404);
            if ((int) $copy['revision'] !== (int) $input['revision']) throw new DomainException('This copy changed. Reload the inventory before saving.', 409);
            if ($copy['status'] === 'loaned' || $db->table('library_loans')->where(['tenant_id' => $identity['tenant_id'], 'copy_id' => $id, 'returned_at' => null])->countAllResults()) throw new DomainException('Return the active loan before editing this copy.', 409);
            $revision = (int) $copy['revision'] + 1;
            if (!$db->table('library_copies')->where(['tenant_id' => $identity['tenant_id'], 'id' => $id])->update(['barcode' => $input['barcode'], 'status' => $input['status'], 'revision' => $revision])) {
                if ((int) $db->error()['code'] === 1062) throw new DomainException('This barcode already belongs to another copy.', 409);
                throw new RuntimeException('The copy could not be saved.');
            }
            if (!$db->table('audit_logs')->insert(['tenant_id' => $identity['tenant_id'], 'actor_user_id' => $identity['user_id'], 'entity_type' => 'library_copy', 'entity_id' => $id,
                    'action' => 'library.copy_updated', 'metadata' => json_encode(['status' => $input['status'], 'revision' => $revision], JSON_THROW_ON_ERROR), 'created_at' => gmdate('Y-m-d H:i:s')])) throw new RuntimeException('The copy could not be saved.');
            $committed = $db->transStatus() && $db->transCommit();
            if (!$committed) throw new RuntimeException('The copy could not be saved.');
            return ['id' => $id, 'revision' => $revision, 'updated' => true];
        } catch (DatabaseException $error) {
            if ((int) $error->getCode() === 1062) throw new DomainException('This barcode already belongs to another copy.', 409);
            throw $error;
        } finally {
            if (!$committed) $db->transRollback();
        }
    }
}
