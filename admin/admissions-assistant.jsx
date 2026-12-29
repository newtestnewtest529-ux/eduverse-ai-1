import React from 'react';

export default function AdmissionsAssistant({faqs,onContact}){
  if(!Array.isArray(faqs)||!faqs.length)return null;
  return <section className="public-card admissions-assistant" aria-labelledby="admissions-assistant-title">
    <h2 id="admissions-assistant-title">Admissions assistant</h2>
    <p>Explore answers approved by the institution. These are written FAQs, not AI-generated advice.</p>
    <div className="admissions-assistant-faqs">
      {faqs.map(({question,answer},index)=><details key={index}>
        <summary>{question}</summary>
        <p>{answer}</p>
      </details>)}
    </div>
    <p>Need more help? An adult learner or parent/guardian can complete the enquiry form to request a counsellor. This does not confirm admission.</p>
    <button type="button" className="primary" onClick={onContact}>Speak to a counsellor</button>
  </section>;
}
