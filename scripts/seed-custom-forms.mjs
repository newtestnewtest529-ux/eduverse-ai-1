import { readFile, writeFile } from 'node:fs/promises';
import assert from 'node:assert/strict';
const root='tmp/demo-workflow/workflow_demo_e98e03b9';
const credentials=JSON.parse(await readFile(root+'/credentials.json','utf8'));
const origin='http://localhost:8080';let headers={'Content-Type':'application/json'};
async function api(path,method='GET',data){const response=await fetch(origin+'/api/v1'+path,{method,headers,body:data===undefined?undefined:JSON.stringify(data)});const result=await response.json();assert.ok(response.ok,path+' '+JSON.stringify(result.messages||result.error));return result;}
const account=await api('/auth/login','POST',{tenant_slug:credentials.workspace,email:credentials.accounts.owner,password:credentials.password});headers={...headers,Authorization:'Bearer '+account.access_token,'X-Tenant-Slug':credentials.workspace};
try{const existing=JSON.parse(await readFile(root+'/custom-forms.json','utf8'));for(const id of Object.values(existing.forms))await api('/forms/'+id);console.log('Existing demo form IDs: '+JSON.stringify(existing.forms));process.exit(0);}catch(error){if(error.code!=='ENOENT')throw error;}
const choices=[{value:'english',label:'English'},{value:'hindi',label:'Hindi'},{value:'marathi',label:'Marathi'}];
const definitions=[
 ['support','platform',{title:'Demo learner support request',description:'Use fictional information to explore conditional fields and private uploads.',context:'standalone',roles:['organization_owner','platform_admin','teacher','student','guardian','parent','accountant','librarian'],sections:[{id:'preferences',title:'Learning preferences',description:'Select the options that apply.'},{id:'support',title:'Supporting information'}],fields:[
  {id:'preferred_language',type:'select',label:'Preferred language',section:'preferences',default:'english',options:choices,required:true},
  {id:'needs_transport',type:'checkbox',label:'Transport assistance needed',section:'preferences',default:false},
  {id:'pickup_point',type:'text',label:'Preferred pickup point',section:'preferences',visibleWhen:{field:'needs_transport',equals:true},requiredWhen:{field:'needs_transport',equals:true},maxLength:180},
  {id:'support_notes',type:'textarea',label:'Support notes',section:'support',help:'Describe the requested support using demo information.',maxLength:2000},
  {id:'supporting_files',type:'upload',label:'Supporting files',section:'support',upload:{types:['png','jpeg','webp','pdf','txt'],maxMb:2,maxFiles:2,imageWidth:1200,imageHeight:1200,requireScan:false}},
  {id:'contacts',type:'repeatable',label:'Additional contacts',section:'support',maxRows:3,fields:[{id:'name',type:'text',label:'Contact name',required:true},{id:'phone',type:'phone',label:'Contact phone'}]},
 ]}],
 ['learner','workspace',{title:'Demo learner additional information',description:'Optional supplemental fields on learner creation.',context:'learner',roles:['organization_owner','platform_admin'],sections:[{id:'preferences',title:'Learner preferences'}],fields:[
  {id:'preferred_language',type:'select',label:'Preferred teaching language',section:'preferences',default:'english',options:choices},
  {id:'previous_training',type:'textarea',label:'Previous training experience',section:'preferences',maxLength:2000},
 ]}],
];
const ids={};for(const [key,scope,schema] of definitions){const form=await api('/forms','POST',{scope,schema});await api('/forms/'+form.id+'/publish','POST',{revision:form.revision});ids[key]=form.id;console.log('Published '+schema.title+' · ID '+form.id);}
await writeFile(root+'/custom-forms.json',JSON.stringify({workspace:credentials.workspace,forms:ids},null,2));
