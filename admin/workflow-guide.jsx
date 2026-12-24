import React from 'react';

export const workflows = {
  people: ['Add people before assigning access', 'Create the learner profile. Enrollment is a separate step that connects the learner to a class or batch.', ['Add the learner with a unique identifier and correct email.', 'Enroll them in Attendance when their group is ready.', 'Use Family to link a guardian with the appropriate permissions.']],
  academic: ['Build your teaching structure', 'A program describes what you teach; a batch is a group taking that program.', ['Create the academic year or training cycle.', 'Create the class or program, then its section or batch.', 'Add subjects before scheduling sessions.']],
  attendance: ['From enrollment to attendance', 'A learner profile alone will not appear in a register. The learner needs an active enrollment for that session date.', ['Create the program, batch, subject, and learner first.', 'Enroll learners in the batch and schedule its session.', 'Open the session register. Check each saved status before leaving.']],
  catalogue: ['Create a course before publishing it', 'The catalogue contains course records; Learning contains the lessons and activities inside them.', ['Create a draft course with a clear title.', 'Open Learning to add and review its content.', 'Publish when ready and confirm learner enrollment and access.']],
  'course-workspace': ['Prepare learning content', 'Learners need course access; creating a course does not automatically enroll everyone.', ['Select the course you want to work on.', 'Add lessons and activities, then review their content.', 'Confirm publication and learner access before sharing the course.']],
  admissions: ['From application to enrollment', 'Receiving an application does not mean the applicant is enrolled.', ['Configure intake and make the application available.', 'Review the submitted details and required documents.', 'Choose the correct destination group when admitting the applicant; verify the resulting learner and enrollment.']],
  finance: ['From invoice to payment', 'An invoice records an amount due. Record a payment only after money has actually been received.', ['Select the correct learner and create the invoice.', 'Check the amount and due date before recording a payment.', 'Verify the remaining balance and receipt. Use reversal to correct a recorded payment while retaining its history.']],
  library: ['From book to loan', 'A book is a catalogue title; a copy is a physical item with its own barcode.', ['Add the book, then add each physical copy with a unique barcode.', 'Select the borrower and available copy to issue a loan.', 'Return or renew the loan as appropriate; review reservation and fine messages before proceeding.']],
  family: ['Connect a guardian safely', 'A guardian account needs a link to a learner and explicit permissions to see that learner’s information.', ['Confirm the learner profile exists.', 'Link the guardian to the correct learner.', 'Review each permission and verify access; remove the link when it is no longer needed.']],
  'school-exams': ['Prepare an assessment', 'Check the teaching group and subject before entering assessment information.', ['Confirm academic structure and learner enrollment.', 'Create the assessment and check dates and scoring settings.', 'Review results before making them available to learners.']],
  'report-cards': ['Review before sharing reports', 'Recorded results and a published report are separate steps.', ['Select the correct academic period and learner group.', 'Review marks and learner details for accuracy.', 'Publish only the reviewed report; confirm the intended audience can access it.']],
  operations: ['Send information to the right audience', 'An announcement and a private message have different audiences.', ['Choose the communication type and intended recipients.', 'Review the text and audience before sending or publishing.', 'Check the resulting status; do not assume an in-app notification proves email delivery.']],
  agenda: ['Find your next activity', 'The agenda brings permitted sessions and deadlines together.', ['Check the selected date range and workspace time zone.', 'Open an activity to take the relevant action.', 'Review reminders separately; a reminder does not complete its activity.']],
  campus: ['Organize campus services', 'Check the learner and service details before creating an assignment.', ['Create the required service records in this module.', 'Assign the correct learner and review any capacity or availability message.', 'Verify the saved assignment before communicating it.']],
  'workspace-reporting': ['Read reports in context', 'A report reflects saved records and the filters you choose.', ['Select the period and relevant filters.', 'Check the source records when a value looks unexpected.', 'Confirm filters before exporting or sharing a report.']],
  'workspace-settings': ['Configure your workspace', 'Profile settings, staff permissions, and subscription access serve different purposes.', ['Save official contact details, time zone, and currency.', 'Invite staff with the minimum role they need.', 'Review teaching access separately from the subscription’s enabled modules.']],
  'school-holidays': ['Plan non-teaching dates', 'Review the date range before adding a holiday.', ['Check the workspace time zone and academic calendar.', 'Save the holiday with a clear name and dates.', 'Review affected scheduled sessions rather than assuming existing sessions were canceled.']],
};

export default function WorkflowGuide({ module, role }) {
  const guide = workflows[module];
  if (!guide || !['organization_owner', 'platform_admin'].includes(role)) return null;
  return <section className="panel admin-workflow-guide" aria-label="Workflow help">
    <details key={module}><summary>How to use this section</summary>
      <h2>{guide[0]}</h2><p>{guide[1]}</p><ol>{guide[2].map(step => <li key={step}>{step}</li>)}</ol>
      <p>If saving fails, read the field message and keep this form open while correcting it. Check the success confirmation before moving to the next task.</p>
    </details>
  </section>;
}
