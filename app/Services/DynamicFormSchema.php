<?php
namespace App\Services;

use DomainException;

final class DynamicFormSchema
{
    public const ROLES = ['organization_owner','platform_admin','teacher','student','guardian','parent','accountant','librarian'];
    public const TYPES = ['text','textarea','email','phone','url','number','currency','date','time','datetime','select','multiselect','radio','checkbox','upload','reference','repeatable'];
    public const CONTEXTS = ['standalone','learner','admission','course','batch','invoice'];
    private static function error(string $message): never { throw new DomainException($message, 400); }
    public static function definition(mixed $schema): array
    {
        if (!is_array($schema) || array_diff(array_keys($schema), ['title','description','context','roles','sections','fields','presentation','review'])) self::error('Use only supported form properties.');
        if (!is_string($schema['title'] ?? null) || trim($schema['title']) === '' || mb_strlen($schema['title']) > 180) self::error('Enter a form title of 1–180 characters.');
        if (!in_array($schema['context'] ?? null, self::CONTEXTS, true)) self::error('Choose a supported form context.');
        if (!is_string($schema['description'] ?? '') || mb_strlen($schema['description'] ?? '') > 2000) self::error('Form description must be at most 2000 characters.');
        if (!in_array($schema['presentation'] ?? 'continuous', ['continuous','steps'], true)) self::error('Choose continuous or guided presentation.');
        if(!in_array($schema['review']??'none',['none','manager'],true))self::error('Choose a supported review workflow.');
        self::roles($schema['roles'] ?? null);
        if (!is_array($schema['sections'] ?? null) || !array_is_list($schema['sections']) || count($schema['sections']) > 20) self::error('Use at most 20 sections.');
        if (($schema['presentation']??'continuous')==='steps' && !$schema['sections']) self::error('Guided forms need at least one section.');
        $sections = [];
        foreach ($schema['sections'] as $section) {
            if (!is_array($section) || array_diff(array_keys($section), ['id','title','description']) || !self::id($section['id'] ?? null) || isset($sections[$section['id']]) || !is_string($section['title'] ?? null) || mb_strlen($section['title']) > 180 || !is_string($section['description'] ?? '') || mb_strlen($section['description'] ?? '') > 2000) self::error('Sections need unique stable IDs, a title and optional plain-text help.');
            $sections[$section['id']] = true;
        }
        self::fields($schema['fields'] ?? null, $sections, $schema['roles']);
        if (strlen(json_encode($schema, JSON_THROW_ON_ERROR)) > 100000) self::error('Form definition exceeds 100 KB.');
        return $schema;
    }
    private static function id(mixed $id): bool { return is_string($id) && preg_match('/\A[a-z][a-z0-9_]{0,49}\z/', $id); }
    private static function roles(mixed $roles): void
    {
        if (!is_array($roles) || !array_is_list($roles) || !$roles || array_filter($roles,fn($role)=>!is_string($role)) || array_diff($roles, self::ROLES)) self::error('Choose supported account roles.');
    }
    private static function fields(mixed $fields, array $sections, array $formRoles, bool $nested = false): void
    {
        if (!is_array($fields) || !array_is_list($fields) || count($fields) > ($nested ? 10 : 60)) self::error('Use up to 60 fields, or ten fields per repeatable group.');
        $ids = []; $earlier = [];
        foreach ($fields as $field) {
            if (!is_array($field) || array_diff(array_keys($field), ['id','type','label','section','width','required','placeholder','help','default','options','min','max','minLength','maxLength','visibleWhen','requiredWhen','viewRoles','editRoles','upload','lookup','fields','maxRows','prefill'])) self::error('Unsupported field configuration.');
            if (!self::id($field['id'] ?? null) || isset($ids[$field['id']])) self::error('Fields need unique stable IDs.');
            $ids[$field['id']] = true;
            if (!in_array($field['type'] ?? null, self::TYPES, true) || ($nested && in_array($field['type'], ['repeatable','upload'], true))) self::error('Unsupported field type or nested upload/group.');
            if(isset($field['prefill'])&&($nested||!in_array($field['prefill'],['current_user_name','current_user_email'],true)||!in_array($field['type'],['text','email'],true)||($field['type']==='email'&&$field['prefill']!=='current_user_email')))self::error('Profile prefill supports current-user name/email on compatible top-level fields.');
            foreach (['label' => 180,'placeholder' => 300,'help' => 2000] as $key => $limit) if (!is_string($field[$key] ?? '') || mb_strlen($field[$key] ?? '') > $limit) self::error('Field text exceeds its allowed length.');
            if (trim($field['label'] ?? '') === '') self::error('Each field needs a label.');
            if (!isset($sections[$field['section'] ?? '']) && !$nested) self::error('Assign every field to an existing section.');
            if (!in_array($field['width'] ?? 'full', ['full','half'], true) || !is_bool($field['required'] ?? false)) self::error('Choose supported field width and required setting.');
            foreach (['viewRoles','editRoles'] as $key) if (isset($field[$key])) { if($field[$key]===[])continue; self::roles($field[$key]); if (array_diff($field[$key], $formRoles)) self::error('Field roles must be included in the form roles.'); }
            if((($field['required']??false)||isset($field['requiredWhen']))&&!array_key_exists('default',$field)&&array_diff($field['viewRoles']??$formRoles,$field['editRoles']??$formRoles))self::error('Required fields must be editable by their viewers or have a valid default.');
            if (array_diff($field['editRoles'] ?? $formRoles, $field['viewRoles'] ?? $formRoles)) self::error('Editable roles must also be able to view the field.');
            foreach (['visibleWhen','requiredWhen'] as $key) if (isset($field[$key])) {
                $rule = $field[$key];
                if (!is_array($rule) || array_diff(array_keys($rule), ['field','equals']) || !isset($earlier[$rule['field'] ?? '']) || !array_key_exists('equals',$rule) || (!is_scalar($rule['equals']) && $rule['equals'] !== null)) self::error('Conditions must compare one earlier field with a scalar value.');
                if (array_diff($field['viewRoles'] ?? $formRoles, $earlier[$rule['field']]['viewRoles'] ?? $formRoles)) self::error('A condition cannot depend on a field hidden from its audience.');
                $sourceType=$earlier[$rule['field']]['type'];
                if(in_array($sourceType,['multiselect','upload','repeatable'],true)&&$rule['equals']!==null)self::error('Conditional comparisons need a scalar source field.');
                if($rule['equals']!==null && (($sourceType==='checkbox'&&!is_bool($rule['equals']))||($sourceType==='reference'&&!is_int($rule['equals']))||(!in_array($sourceType,['checkbox','reference'],true)&&!is_string($rule['equals']))))self::error('Condition values must match the source field type (numbers/currency use decimal strings).');
            }
            foreach (['min','max'] as $key) if (isset($field[$key]) && (!is_numeric($field[$key]) || !is_finite((float)$field[$key]))) self::error('Numeric limits must be finite numbers.');
            foreach (['minLength','maxLength','maxRows'] as $key) if (isset($field[$key]) && (!is_int($field[$key]) || $field[$key] < ($key==='maxRows'?1:0) || $field[$key] > ($key === 'maxRows' ? 10 : 16000))) self::error('Use supported length or repeat limits.');
            if (($field['min'] ?? -INF) > ($field['max'] ?? INF) || ($field['minLength'] ?? 0) > ($field['maxLength'] ?? 16000)) self::error('Minimum must not exceed maximum.');
            if (in_array($field['type'], ['select','multiselect','radio'], true)) {
                if (!is_array($field['options'] ?? null) || !array_is_list($field['options']) || count($field['options']) < 1 || count($field['options']) > 100) self::error('Choice fields need 1–100 options.');
                $values = [];
                foreach ($field['options'] as $option) {
                    if (!is_array($option) || array_diff(array_keys($option), ['value','label']) || !is_string($option['value'] ?? null) || $option['value'] === '' || mb_strlen($option['value']) > 100 || isset($values[$option['value']]) || !is_string($option['label'] ?? null) || mb_strlen($option['label']) > 180) self::error('Options need unique nonempty values and labels.');
                    $values[$option['value']] = true;
                }
            }
            if ($field['type'] === 'reference' && !in_array($field['lookup'] ?? null, ['learners','programs','batches'], true)) self::error('Choose an approved reference source.');
            if ($field['type'] === 'reference' && array_diff($field['viewRoles'] ?? $formRoles, ['organization_owner','platform_admin','teacher'])) self::error('Reference controls are restricted to authorized managers/teachers.');
            if ($field['type'] === 'upload') {
                $upload = $field['upload'] ?? [];
                if (!is_array($upload) || array_diff(array_keys($upload), ['types','maxMb','maxFiles','imageWidth','imageHeight','requireScan']) || !is_array($upload['types'] ?? null) || !$upload['types'] || array_diff($upload['types'], ['png','jpeg','webp','pdf','txt'])) self::error('Choose supported upload types.');
                if (isset($upload['requireScan']) && !is_bool($upload['requireScan'])) self::error('Scan policy must be true or false.');
                foreach (['maxMb' => 4, 'maxFiles' => 5, 'imageWidth' => 1600, 'imageHeight' => 1600] as $key => $limit) if (isset($upload[$key]) && (!is_int($upload[$key]) || $upload[$key] < 1 || $upload[$key] > $limit)) self::error('Upload size, count or resize setting exceeds the platform limit.');
            }
            if ($field['type'] === 'repeatable') self::fields($field['fields'] ?? [], [], $field['viewRoles'] ?? $formRoles, true);
            if (array_key_exists('default', $field) && ((is_array($field['default'])&&$field['type']!=='multiselect') || in_array($field['type'], ['upload','reference','repeatable'], true))) self::error('This field type does not support defaults.');
            if(array_key_exists('default',$field)) { $copy=$field;unset($copy['visibleWhen'],$copy['requiredWhen'],$copy['viewRoles'],$copy['editRoles']);$copy['required']=false;self::validate([$copy],[$field['id']=>$field['default']],['role'=>$formRoles[0],'tenant_id'=>0,'user_id'=>0],0,0); }
            $earlier[$field['id']] = $field;
        }
    }
    public static function visible(array $field, array $values, string $role): bool
    {
        return in_array($role, $field['viewRoles'] ?? self::ROLES, true) && (!isset($field['visibleWhen']) || (($values[$field['visibleWhen']['field']] ?? null) === $field['visibleWhen']['equals']));
    }
    public static function validate(array $fields, mixed $values, array $identity, int $form, int $version, bool $nested = false, array $existing = [], bool $partial = false): array
    {
        if (!is_array($values) || ($values && array_is_list($values))) self::error('Form values must be an object.');
        if(strlen(json_encode($values,JSON_THROW_ON_ERROR))>256*1024)self::error('Form submission exceeds 256 KB.');
        if (array_diff(array_keys($values), array_column($fields, 'id'))) self::error('Unknown field IDs are not accepted.');
        $result = [];
        foreach ($fields as $field) {
            $id = $field['id']; $role = $identity['role'];
            $visible = self::visible($field, $result, $role);
            if (!$visible || !in_array($role, $field['editRoles'] ?? self::ROLES, true)) {
                if (array_key_exists($id, $values)) self::error('A hidden or read-only field cannot be submitted: ' . $field['label']);
                if($visible && array_key_exists('default',$field)) {$copy=$field;unset($copy['viewRoles'],$copy['editRoles'],$copy['visibleWhen'],$copy['requiredWhen']);$result+=self::validate([$copy],[$id=>$field['default']],$identity,$form,$version);}
                continue;
            }
            $value = $values[$id] ?? ($field['default'] ?? null);
            $required = !$partial && (($field['required'] ?? false) || (isset($field['requiredWhen']) && (($result[$field['requiredWhen']['field']] ?? null) === $field['requiredWhen']['equals'])));
            $empty = $value === null || $value === '' || $value === [] || ($field['type'] === 'checkbox' && $required && $value === false);
            if ($empty) { if ($required) self::error($field['label'] . ' is required.'); continue; }
            $type = $field['type'];
            if ($type === 'repeatable') {
                if (!is_array($value) || !array_is_list($value) || count($value) > ($field['maxRows'] ?? 5)) self::error($field['label'] . ': too many repeated rows.');
                $value = array_map(fn ($row) => self::validate($field['fields'], $row, $identity, $form, $version, true, [], $partial), $value);
            } elseif ($type === 'checkbox') { if (!is_bool($value)) self::error($field['label'] . ' must be true or false.'); }
            elseif ($type === 'multiselect') {
                if (!is_array($value) || !array_is_list($value) || count($value) > 100 || count(array_unique($value, SORT_REGULAR)) !== count($value)) self::error('Choose valid distinct values for ' . $field['label']);
                foreach ($value as $item) if (!is_string($item) || !in_array($item, array_column($field['options'],'value'), true)) self::error('Unsupported choice for ' . $field['label']);
            } elseif ($type === 'upload') {
                if (!is_array($value) || !array_is_list($value) || count($value) > ($field['upload']['maxFiles'] ?? 1) || count(array_unique($value,SORT_REGULAR))!==count($value)) self::error('Choose distinct files within the limit for ' . $field['label']);
                foreach ($value as $file) {
                    $query=db_connect()->table('dynamic_form_files')->where(['id'=>$file,'tenant_id'=>$identity['tenant_id'],'form_id'=>$form,'version_id'=>$version,'field_id'=>$id]);
                    if (!in_array($file,$existing[$id] ?? [],true)) $query->where('user_id',$identity['user_id']);
                    if (!is_int($file) || !$query->countAllResults()) self::error('Invalid file reference for ' . $field['label']);
                }
            } elseif ($type === 'reference') {
                if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || !DynamicForms::referenceAllowed($identity, $field['lookup'], (int)$value)) self::error('Choose an authorized reference for ' . $field['label']);
                $value = (int)$value;
            } elseif (in_array($type, ['number','currency'], true)) {
                if ((!is_string($value) && !is_int($value) && !is_float($value)) || !is_numeric($value) || !is_finite((float)$value) || ($type === 'currency' && !preg_match('/\A-?\d{1,10}(?:\.\d{1,2})?\z/',(string)$value))) self::error('Enter a valid ' . $field['label']);
                if ((float)$value < ($field['min'] ?? -INF) || (float)$value > ($field['max'] ?? INF)) self::error($field['label'] . ' is outside the allowed range.');
                $value = (string)$value;
            } else {
                if (!is_string($value) || mb_strlen($value) < ($field['minLength'] ?? 0) || mb_strlen($value) > ($field['maxLength'] ?? ($type === 'textarea' ? 16000 : 2000))) self::error('Check the length of ' . $field['label']);
                if (in_array($type, ['select','radio'], true) && !in_array($value,array_column($field['options'],'value'),true)) self::error('Unsupported choice for ' . $field['label']);
                if ($type === 'email' && !filter_var($value,FILTER_VALIDATE_EMAIL)) self::error('Enter a valid email for ' . $field['label']);
                if ($type === 'url' && (!filter_var($value,FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($value,PHP_URL_SCHEME) ?? ''),['http','https'],true))) self::error('Enter an HTTP(S) URL for ' . $field['label']);
                if ($type === 'phone' && !preg_match('/\A\+?[0-9][0-9 ().-]{4,31}\z/',$value)) self::error('Enter a valid phone for ' . $field['label']);
                if (in_array($type,['date','time','datetime'],true)) {
                    $format = ['date'=>'Y-m-d','time'=>'H:i','datetime'=>'Y-m-d\TH:i'][$type];
                    $date = \DateTimeImmutable::createFromFormat('!' . $format,$value);
                    if (!$date || $date->format($format) !== $value) self::error('Enter a valid date/time for ' . $field['label']);
                }
            }
            $result[$id] = $value;
        }
        return $result;
    }
    public static function redact(array $fields, array $values, string $role): array
    {
        $result = [];
        foreach ($fields as $field) if (self::visible($field,$values,$role) && array_key_exists($field['id'],$values)) {
            $value = $values[$field['id']];
            if ($field['type'] === 'repeatable') $value = array_map(fn($row)=>self::redact($field['fields'],$row,$role),$value);
            $result[$field['id']] = $value;
        }
        return $result;
    }
}
