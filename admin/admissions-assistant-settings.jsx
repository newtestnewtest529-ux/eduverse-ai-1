import React from 'react';

export default function AdmissionsAssistantSettings({value,onChange,disabled,allowed}){
  const {enabled,faqs}=value;
  const update=(index,key,text)=>onChange({...value,faqs:faqs.map((item,i)=>i===index?{...item,[key]:text}:item)});
  const addQuestion=()=>onChange({...value,faqs:[...faqs,{question:'',answer:''}]});
  const removeQuestion=index=>onChange({...value,faqs:faqs.filter((_,i)=>i!==index)});
  return <fieldset disabled={disabled}>
    <legend>Workforce · Admissions assistant</legend>
    {!allowed&&<p role="status">This workspace does not currently have active admissions-assistant access. You can save approved content, but it will remain hidden from the public until the platform grants access and admissions is enabled.</p>}
    <p>Publish institution-approved, public information only. Never include student records, personal contact details or confidential information. Answers are shown as written, without generative AI.</p>
    <label><input type="checkbox" checked={enabled} onChange={event=>onChange({...value,enabled:event.target.checked})}/>Enable approved answers on the public enquiry page</label>
    {faqs.map((faq,index)=><fieldset key={index}>
      <legend>Approved FAQ {index+1}</legend>
      <label>Question<input required maxLength={180} value={faq.question} onChange={event=>update(index,'question',event.target.value)}/></label>
      <label>Answer<textarea required maxLength={1000} value={faq.answer} onChange={event=>update(index,'answer',event.target.value)}/></label>
      <button type="button" onClick={()=>removeQuestion(index)}>Remove FAQ {index+1}</button>
    </fieldset>)}
    <button type="button" disabled={faqs.length>=20} onClick={addQuestion}>Add approved FAQ</button>
    {enabled&&!faqs.length&&<p role="status">Add at least one FAQ before enabling the assistant.</p>}
    <p>Save enquiry publication to approve these answers. Disabling the assistant hides all answers from new public page loads.</p>
  </fieldset>;
}
