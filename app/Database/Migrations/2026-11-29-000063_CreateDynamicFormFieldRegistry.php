<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
final class CreateDynamicFormFieldRegistry extends Migration
{
    public function up():void
    {
        $this->db->query("CREATE TABLE dynamic_form_field_registry (form_id BIGINT UNSIGNED NOT NULL,field_path VARCHAR(160) NOT NULL,field_type VARCHAR(24) NOT NULL,PRIMARY KEY(form_id,field_path),FOREIGN KEY(form_id) REFERENCES dynamic_forms(id) ON DELETE CASCADE) ENGINE=InnoDB");
        $fields=function(array $items,string $prefix='')use(&$fields):array{$result=[];foreach($items as $field){$key=$prefix.$field['id'];$result[$key]=$field['type'];if($field['type']==='repeatable')$result+=$fields($field['fields'],$key.'.');}return $result;};
        $last=0;
        do{$rows=$this->db->table('dynamic_form_versions')->where('id >',$last)->orderBy('id')->get(100)->getResultArray();foreach($rows as $version){foreach($fields(json_decode($version['definition'],true)['fields']) as $path=>$type)$this->db->table('dynamic_form_field_registry')->ignore(true)->insert(['form_id'=>$version['form_id'],'field_path'=>$path,'field_type'=>$type]);$last=(int)$version['id'];}}while(count($rows)===100);
    }
    public function down():void{$this->forge->dropTable('dynamic_form_field_registry');}
}
