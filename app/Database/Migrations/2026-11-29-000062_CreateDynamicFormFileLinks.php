<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateDynamicFormFileLinks extends Migration
{
    public function up():void
    {
        $this->db->query("CREATE TABLE dynamic_form_entry_files (entry_id BIGINT UNSIGNED NOT NULL,file_id BIGINT UNSIGNED NOT NULL,tenant_id BIGINT UNSIGNED NOT NULL,PRIMARY KEY(entry_id,file_id),INDEX(file_id,tenant_id),FOREIGN KEY(entry_id) REFERENCES dynamic_form_entries(id) ON DELETE CASCADE,FOREIGN KEY(file_id) REFERENCES dynamic_form_files(id),FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE) ENGINE=InnoDB");
        foreach($this->db->table('dynamic_form_entries')->get()->getResultArray() as $entry){
            $version=$this->db->table('dynamic_form_versions')->where('id',$entry['version_id'])->get()->getRowArray();$values=json_decode($entry['data'],true);
            foreach(json_decode($version['definition'],true)['fields'] as $field)if($field['type']==='upload')foreach($values[$field['id']]??[] as $file)if($this->db->table('dynamic_form_files')->where(['id'=>$file,'tenant_id'=>$entry['tenant_id']])->countAllResults())$this->db->table('dynamic_form_entry_files')->ignore(true)->insert(['entry_id'=>$entry['id'],'file_id'=>$file,'tenant_id'=>$entry['tenant_id']]);
        }
    }
    public function down():void{$this->forge->dropTable('dynamic_form_entry_files');}
}
