<?php

namespace App\Controllers\Api\V1;

use App\Services\AuthService;
use App\Services\InstitutionProfile;
use App\Services\SessionConflicts;
use CodeIgniter\RESTful\ResourceController;

final class InstitutionProfileController extends ResourceController
{
    protected $format = 'json';
    private const RULES = [
        'contact_email' => 'permit_empty|valid_email|max_length[254]',
        'contact_phone' => 'permit_empty|max_length[32]',
        'address' => 'permit_empty|max_length[255]',
        'city' => 'permit_empty|max_length[100]',
        'region' => 'permit_empty|max_length[100]',
        'postal_code' => 'permit_empty|max_length[24]',
        'country' => 'permit_empty|max_length[80]',
        'timezone' => 'permit_empty|max_length[80]',
        'currency' => 'permit_empty|in_list[INR,USD,EUR,GBP]',
        'website' => 'permit_empty|max_length[500]',
        'logo_url' => 'permit_empty|max_length[500]',
        'tagline' => 'permit_empty|max_length[180]',
        'founded_on' => 'permit_empty|valid_date[Y-m-d]',
    ];

    public function index()
    {
        $identity = $this->owner();
        if (!$identity) return $this->failForbidden();
        $defaults = array_fill_keys(array_keys(self::RULES), '');
        $profile = InstitutionProfile::read(db_connect(), $identity['tenant_id']);
        return $this->respond(['profile' => array_intersect_key($profile, $defaults) + $defaults, 'logo' => \App\Services\WorkspaceLogo::read($identity['tenant_id'], $profile)]);
    }

    public function save()
    {
        $identity = $this->owner();
        if (!$identity) return $this->failForbidden();
        $payload = $this->request->getJSON(true);
        if (!is_array($payload) || array_diff_key($payload, self::RULES)) {
            return $this->failValidationErrors(['profile' => 'Enter valid institution profile fields.']);
        }
        $data = array_fill_keys(array_keys(self::RULES), '');
        foreach ($payload as $field => $value) {
            if (!is_string($value)) return $this->failValidationErrors([$field => 'Enter a text value.']);
            $data[$field] = trim($value);
        }
        if (!$this->validateData($data, self::RULES)) return $this->failValidationErrors($this->validator->getErrors());
        if ($data['timezone'] !== '' && !in_array($data['timezone'], timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true)) {
            return $this->failValidationErrors(['timezone' => 'Enter an IANA time zone, such as Asia/Kolkata.']);
        }
        if ($data['contact_phone'] !== '' && !preg_match('/\A\+?[0-9][0-9 ().-]{4,31}\z/', $data['contact_phone'])) {
            return $this->failValidationErrors(['contact_phone' => 'Enter a phone number with its country code.']);
        }
        foreach (['website', 'logo_url'] as $field) {
            if ($data[$field] !== '' && (!filter_var($data[$field], FILTER_VALIDATE_URL)
                || strtolower(parse_url($data[$field], PHP_URL_SCHEME) ?? '') !== 'https'
                || parse_url($data[$field], PHP_URL_USER) !== null)) {
                return $this->failValidationErrors([$field => 'Enter an HTTPS URL.']);
            }
        }
        if ($data['founded_on'] !== '' && $data['founded_on'] > gmdate('Y-m-d')) {
            return $this->failValidationErrors(['founded_on' => 'The founding date cannot be in the future.']);
        }
        $db = db_connect();
        $tenant = $identity['tenant_id'];
        $now = gmdate('Y-m-d H:i:s');
        $profileJson = json_encode($data, JSON_THROW_ON_ERROR);
        $db->transStart();
        if (!SessionConflicts::lockWorkspace($db, $tenant)) {
            $db->transRollback();
            return $this->failForbidden('Workspace unavailable.');
        }
        $db->query('INSERT INTO tenant_settings (tenant_id,setting_key,setting_value,updated_at) VALUES (?,?,?,?)
            ON DUPLICATE KEY UPDATE setting_value=?,updated_at=?',
            [$tenant, InstitutionProfile::KEY, $profileJson, $now, $profileJson, $now]);
        $db->table('audit_logs')->insert([
            'tenant_id' => $tenant, 'actor_user_id' => $identity['user_id'], 'action' => 'workspace.profile_updated',
            'entity_type' => 'tenant', 'entity_id' => $tenant, 'created_at' => $now,
        ]);
        if (!$db->transComplete()) return $this->failServerError('The profile could not be saved.');
        return $this->respond(['profile' => $data, 'logo' => \App\Services\WorkspaceLogo::read($tenant, $data)]);
    }

    private function owner(): ?array
    {
        $this->response->setHeader('Cache-Control', 'no-store');
        $identity = (new AuthService())->authenticate($this->request);
        return in_array($identity['role'] ?? '', ['organization_owner', 'platform_admin'], true) ? $identity : null;
    }
}
