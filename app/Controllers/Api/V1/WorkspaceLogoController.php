<?php
namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\WorkspaceLogo;
use CodeIgniter\RESTful\ResourceController;

final class WorkspaceLogoController extends ResourceController
{
    protected $format = 'json';
    private function owner(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return $identity && in_array($identity['role'], ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }
    public function upload()
    {
        $identity = $this->owner();
        if (!$identity) return $this->failForbidden();
        if (!service('throttler')->check('workspace-logo-' . $identity['tenant_id'], 20, 60)) return $this->fail('Too many logo upload attempts. Try again in a minute.', 429);
        $file = $this->request->getFile('logo');
        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];
        $extension = $file ? strtolower(pathinfo($file->getClientName(), PATHINFO_EXTENSION)) : '';
        if (!$file || !$file->isValid() || $file->getSize() < 1 || $file->getSize() > 4 * 1024 * 1024 || !isset($types[$extension]) || $file->getMimeType() !== $types[$extension]) return $this->failValidationErrors(['logo' => 'Choose a PNG, JPEG or WebP image of 4 MB or less. SVG and animated GIF are not supported.']);
        $size = @getimagesize($file->getTempName());
        if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] > 4096 || $size[1] > 4096 || $size[0] * $size[1] > 8000000 || ($size['mime'] ?? '') !== $types[$extension]) return $this->failValidationErrors(['logo' => 'Use a valid image no larger than 4096 pixels per side and 8 megapixels.']);
        $source = @imagecreatefromstring(file_get_contents($file->getTempName()));
        if (!$source) return $this->failValidationErrors(['logo' => 'This image could not be decoded. Choose another file.']);
        try {
            if ($types[$extension] === 'image/jpeg') {
                $orientation = (int) (@exif_read_data($file->getTempName())['Orientation'] ?? 1);
                if (in_array($orientation, [2, 4, 5, 7], true)) imageflip($source, IMG_FLIP_HORIZONTAL);
                $angle = match ($orientation) { 3, 4 => 180, 6, 7 => -90, 5, 8 => 90, default => 0 };
                if ($angle) { $rotated = imagerotate($source, $angle, 0); imagedestroy($source); $source = $rotated; }
            }
            $ratio = min(1, 512 / imagesx($source), 256 / imagesy($source));
            $width = max(1, (int) round(imagesx($source) * $ratio)); $height = max(1, (int) round(imagesy($source) * $ratio));
            $target = imagecreatetruecolor($width, $height);
            imagealphablending($target, false); imagesavealpha($target, true);
            imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
            imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
            ob_start(); imagepng($target, null, 9); $bytes = ob_get_clean(); imagedestroy($target);
            if (strlen($bytes) > 256 * 1024) return $this->failValidationErrors(['logo' => 'The processed logo is too detailed. Choose a simpler logo image.']);
            $logo = ['url' => 'data:image/png;base64,' . base64_encode($bytes), 'width' => $width, 'height' => $height];
            return $this->persist($identity, $logo);
        } finally { imagedestroy($source); }
    }
    public function remove()
    {
        $identity = $this->owner();
        return $identity ? $this->persist($identity, null) : $this->failForbidden();
    }
    private function persist(array $identity, ?array $logo)
    {
        $db = db_connect(); $tenant = $identity['tenant_id'];
        if (!$db->transBegin()) return $this->failServerError('Logo could not be saved.');
        $committed = false;
        try {
            if (!$db->query('SELECT id FROM tenants WHERE id=? FOR UPDATE', [$tenant])->getRowArray()) return $this->failForbidden();
            if ($logo) $db->query('INSERT INTO tenant_settings (tenant_id,setting_key,setting_value,updated_at) VALUES (?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=UTC_TIMESTAMP()', [$tenant, WorkspaceLogo::KEY, json_encode($logo, JSON_THROW_ON_ERROR)]);
            else $db->table('tenant_settings')->where(['tenant_id' => $tenant, 'setting_key' => WorkspaceLogo::KEY])->delete();
            $db->table('audit_logs')->insert(['tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'], 'action' => $logo ? 'workspace.logo_uploaded' : 'workspace.logo_removed', 'entity_type' => 'tenant', 'entity_id' => $tenant, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $committed = $db->transStatus() && $db->transCommit();
            return $committed ? $this->respond(['logo' => WorkspaceLogo::read($tenant)]) : $this->failServerError('Logo could not be saved.');
        } finally { if (!$committed) $db->transRollback(); }
    }
}
