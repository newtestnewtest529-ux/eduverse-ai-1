import {readFile,writeFile} from 'node:fs/promises';
import {randomUUID} from 'node:crypto';
import assert from 'node:assert/strict';
const directory='tmp/demo-workflow/workflow_demo_e98e03b9';
const credentials=JSON.parse(await readFile(directory+'/credentials.json','utf8'));
const origin='http://localhost:8080';let headers={'Content-Type':'application/json'};
async function api(path,method='GET',data){const response=await fetch(origin+'/api/v1'+path,{method,headers,body:data===undefined?undefined:JSON.stringify(data)});const result=await response.json();assert.ok(response.ok,path+' '+JSON.stringify(result.messages||result.error));return result;}
const login=await api('/auth/login','POST',{tenant_slug:credentials.workspace,email:credentials.accounts.owner,password:credentials.password});
headers={...headers,Authorization:'Bearer '+login.access_token,'X-Tenant-Slug':credentials.workspace};
try{const saved=JSON.parse(await readFile(directory+'/enquiry-journey.json','utf8'));await api('/forms/'+saved.form_id);await api('/enquiries/'+saved.enquiry_id);console.log('Existing demo enquiry verified: '+saved.public_path);process.exit(0);}catch(error){if(error.code!=='ENOENT')throw error;}
const template=(await api('/forms/templates')).data.find(item=>item.id==='course-enquiry').schema;
const schema={...template,title:'Demo course enquiries',description:'Use fictional information to explore enquiry, counselling and application workflows.'};
const form=await api('/forms','POST',{schema}),published=await api('/forms/'+form.id+'/publish','POST',{revision:1});
const config={revision:0,version_id:published.version_id,slug:'demo-courses',enabled:true,expires_at:null,fields:schema.fields.map(field=>field.id),mapping:{name:'name',email:'email',phone:'phone',program:'course'},consent_text:'I agree that this demo institution may use my fictional details to demonstrate enquiry follow-up.'};
const link=await api('/forms/'+form.id+'/enquiry-publication','PUT',config);
await api('/public-enquiries/'+credentials.workspace+'/demo-courses','POST',{version_id:published.version_id,publication_revision:1,request_key:randomUUID(),data:{name:'Demo learner enquiry',email:'demo-enquiry@example.test',phone:'+91 9000000000',course:'Foundation program',questions:'Fictional enquiry for exploring the admissions workflow.'},consent:true,marketing_opt_in:false});
const row=(await api('/enquiries?search=demo-enquiry%40example.test')).data[0];
await api('/enquiries/'+row.id,'PUT',{revision:1,status:'contacted',assigned_to:login.user_id,note:'Demo: contact stage recorded using fictional information.'});
await api('/enquiries/'+row.id,'PUT',{revision:2,status:'counselled',follow_up_at:new Date(Date.now()+86400000).toISOString().slice(0,16),note:'Demo: counselling completed; verify applicant identity, academic year and document requirements before conversion.'});
await writeFile(directory+'/enquiry-journey.json',JSON.stringify({form_id:form.id,enquiry_id:row.id,public_path:link.path},null,2));
console.log('Demo enquiry ready: '+link.path+' | enquiry #'+row.id);
