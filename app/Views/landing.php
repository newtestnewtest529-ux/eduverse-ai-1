<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="<?= esc($discovery['description'], 'attr') ?>">
  <meta name="robots" content="<?= esc($discovery['robots'], 'attr') ?>">
  <link rel="canonical" href="<?= esc($discovery['canonical'], 'attr') ?>">
  <title>EduVerse AI | LMS for schools, coaching institutes and training centers</title>
  <meta property="og:type" content="website">
  <meta property="og:title" content="EduVerse AI | LMS for schools, coaching institutes and training centers">
  <meta property="og:site_name" content="EduVerse AI">
  <meta property="og:description" content="<?= esc($discovery['description'], 'attr') ?>">
  <meta property="og:url" content="<?= esc($discovery['canonical'], 'attr') ?>">
  <meta property="og:image" content="<?= esc($discovery['canonical'] . 'previews/institute-attendance.jpg', 'attr') ?>">
  <meta property="og:image:alt" content="EduVerse attendance register with fictional sample learners">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="EduVerse AI | Learning and education management">
  <meta name="twitter:description" content="<?= esc($discovery['description'], 'attr') ?>">
  <meta name="twitter:image" content="<?= esc($discovery['canonical'] . 'previews/institute-attendance.jpg', 'attr') ?>">
  <script type="application/ld+json"><?= json_encode($discoveryGraph, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?></script>
  <link rel="stylesheet" href="/fonts.css">
  <link rel="stylesheet" href="/landing.css">
  <script src="/landing.js" defer></script>
</head>
<body>
  <a class="skip" href="#main">Skip to content</a>
  <header class="site-header">
    <div class="wrap header-inner">
      <a class="wordmark" href="/"><span class="logo" aria-hidden="true">e</span><span>eduverse<span class="accent">.ai</span></span></a>
      <nav aria-label="Main navigation">
        <a href="#for-schools">For schools</a>
        <a href="#for-institutes">For institutes</a>
        <a href="#getting-started">Getting started</a>
      </nav>
      <div class="header-actions"><a class="sign-in" href="/sign-in">Sign in</a><a class="button small primary header-create" href="/register">Create workspace</a></div>
    </div>
  </header>
  <main id="main" tabindex="-1">
    <section class="hero" aria-labelledby="hero-title">
      <div class="wrap hero-inner">
        <div class="hero-content">
          <p class="eyebrow">The connected education workspace</p>
          <h1 id="hero-title"><span>One workspace.</span> <em>More room to teach.</em></h1>
          <p class="hero-description">Bring lessons, learners and everyday administration together. Built for schools, coaching institutes and training centers.</p>
          <div class="actions">
            <a class="button primary" href="/register">Create a workspace</a>
            <a class="button secondary" href="/demo"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m10 8 6 4-6 4z"/></svg>Try a sample workspace</a>
          </div>
          <p class="hero-note"><a href="#product-tour">Watch the platform tour · under 2 minutes</a> · Explore fictional records without an account.</p>
          <ul class="hero-assurances" aria-label="Platform essentials">
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6z"/><path d="m8 12 3 3 5-6"/></svg>Role-based access</li>
            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 9h18M7 6.5h1M10 6.5h1"/></svg>Works in your browser</li>
          </ul>
        </div>
        <div class="hero-visual">
        <div class="hero-preview-backdrop" aria-hidden="true"></div>
        <div class="hero-product" aria-label="Interactive sample workspace">
          <div class="hero-preview-bar"><span class="hero-preview-mark" aria-hidden="true">e</span><strong>Inside your workspace</strong><span class="sample-label">Fictional sample</span></div>
          <div class="hero-audience-tabs" role="tablist" aria-label="Sample workspace type"><button type="button" role="tab" id="hero-school-tab" aria-controls="hero-school" aria-selected="true">School</button><button type="button" role="tab" id="hero-institute-tab" aria-controls="hero-institute" aria-selected="false" tabindex="-1">Institute</button></div>
          <div id="hero-school" role="tabpanel" aria-labelledby="hero-school-tab" tabindex="0">
            <div class="hero-preview-heading"><div><p>Northstar School</p><h2>A clear view of the day.</h2></div><span class="preview-status">School sample</span></div>
            <div class="hero-sample-metrics"><div><span>Learners</span><strong>240</strong></div><div><span>Classes today</span><strong>12</strong></div><div><span>To review</span><strong>4</strong></div></div>
            <div class="hero-sample-schedule"><h3>Teaching schedule</h3><div><span class="sample-time">09:00</span><div><strong>Mathematics</strong><span>Grade 8 · Section A</span></div><span class="sample-chip">Attendance</span></div><div><span class="sample-time">10:30</span><div><strong>Science</strong><span>Grade 9 · Section B</span></div><span class="sample-chip neutral">Lesson ready</span></div></div>
            <a class="hero-demo-link" href="/demo/school">Explore the school sample</a>
          </div>
          <div id="hero-institute" role="tabpanel" aria-labelledby="hero-institute-tab" tabindex="0" hidden>
            <div class="hero-preview-heading"><div><p>Northstar Institute</p><h2>Every batch, in focus.</h2></div><span class="preview-status">Institute sample</span></div>
            <div class="hero-sample-metrics"><div><span>Learners</span><strong>80</strong></div><div><span>Batches</span><strong>6</strong></div><div><span>To review</span><strong>3</strong></div></div>
            <div class="hero-sample-schedule"><h3>Teaching schedule</h3><div><span class="sample-time">08:00</span><div><strong>Mathematics Foundation</strong><span>Morning batch · Classroom 1</span></div><span class="sample-chip">Attendance</span></div><div><span class="sample-time">17:00</span><div><strong>Science Foundation</strong><span>Evening batch · Classroom 2</span></div><span class="sample-chip neutral">Lesson ready</span></div></div>
            <a class="hero-demo-link" href="/demo/coaching">Explore the institute sample</a>
          </div>
          <p class="hero-preview-note">Illustrative records. Open the sample workspace to explore working screens.</p>
        </div>
        <div class="hero-classroom-card">
          <img src="/previews/classroom-editorial.jpg" width="112" height="82" loading="lazy" decoding="async" alt="An educator and learners discussing work together">
          <div><span class="classroom-card-label">Made for the classroom</span><strong>People at the heart.<br>Everything connected.</strong></div>
        </div>
        </div>
      </div>
      <div class="wrap hero-capability-strip" aria-label="Explore the platform">
        <span>A connected day,<br><strong>from first lesson to last task.</strong></span>
        <a href="#workflows">Manage your institution</a>
        <a href="#product-title">Deliver learning</a>
        <a href="#roles">Connect every role</a>
      </div>
    </section>

    <?php if (!empty($productTour)): ?>
    <section class="wrap landing-product-tour" id="product-tour" aria-labelledby="tour-title">
      <div><p class="eyebrow">SEE THE WORKSPACE IN ACTION</p><h2 id="tour-title"><?= esc($productTour['title']) ?></h2><p><?= esc($productTour['body']) ?></p><p>Play when you are ready. Voice narration, captions and a transcript are included.</p></div>
      <div>
      <?php if (!empty($productTour['variants'])): ?>
      <div class="tour-language-picker" role="group" aria-label="Video narration language">
        <?php foreach ($productTour['variants'] as $language=>$variant): ?>
        <button class="button secondary" type="button" data-tour-language="<?= esc($language, 'attr') ?>" aria-pressed="<?= $language==='en'?'true':'false' ?>" lang="<?= esc($language,'attr') ?>"><?= esc($variant['label']) ?></button>
        <?php endforeach; ?>
      </div>
      <script id="tour-language-data" type="application/json"><?= json_encode($productTour['variants'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
      <p id="tour-language-status" class="definition-note" role="status">English narration · Choose Hindi or Marathi above. Natural-sounding synthetic voices.</p>
      <noscript><p>Hindi: <a href="/product-media/walkthrough-hi.mp4">हिन्दी वीडियो</a> · Marathi: <a href="/product-media/walkthrough-mr.mp4">मराठी व्हिडिओ</a></p></noscript>
      <?php endif; ?>
      <video controls playsinline preload="none" poster="/previews/institute-attendance.jpg" aria-label="<?= esc($productTour['title'],'attr') ?>"><source src="<?= esc($productTour['video_url'] ?? '/product-tour/'.(int)$productTour['id'].'/video', 'attr') ?>" type="video/mp4"><track kind="captions" srclang="<?= esc($productTour['language'],'attr') ?>" label="Captions" src="<?= esc($productTour['captions_url'] ?? '/product-tour/'.(int)$productTour['id'].'/captions', 'attr') ?>" default></video><details><summary>Read product video transcript</summary><p><?= esc($productTour['transcript']) ?></p></details></div>
    </section>
    <?php endif; ?>
    <section class="wrap product-definition" id="about-eduverse" aria-labelledby="definition-title">
      <div><p class="eyebrow">The platform, at a glance</p><h2 id="definition-title">What is EduVerse AI?</h2></div>
      <div><p>EduVerse AI is a web-based learning management and education management platform for schools, coaching institutes and training centers. Manage course lessons, assignment submissions, attendance and academic setup in role-based institution workspaces.</p><p class="definition-note">Admissions, finance, timed quizzes and exams, report cards and other optional modules depend on the workspace’s enabled subscription. <a href="#product-questions">See capabilities and availability</a>.</p></div>
    </section>
    <section class="wrap workflow-section" id="workflows" aria-labelledby="workflow-title">
      <div class="section-heading">
        <h2 id="workflow-title">A school day. A coaching batch.</h2>
      </div>
      <div class="audience-grid">
        <article class="audience-card school-card" id="for-schools" data-reveal>
          <h3>For schools</h3>
          <p>Take a student from application to report card.</p>
          <ol>
            <li><strong>Review admissions</strong><span>Collect applications and documents online. Place admitted students in a class.</span></li>
            <li><strong>Run the school day</strong><span>Record attendance, publish lessons, and manage assignments and exams.</span></li>
            <li><strong>Keep families informed</strong><span>Publish report cards and share fee records with authorized guardians.</span></li>
          </ol>
          <div class="audience-actions"><a class="button secondary" href="/register/school">Create a school workspace</a><a href="/demo/school">Explore the school sample</a></div>
        </article>
        <article class="audience-card institute-card" id="for-institutes" data-reveal>
          <h3>For institutes</h3>
          <p>Set up coaching programs and training batches.</p>
          <ol>
            <li><strong>Build a batch</strong><span>Create a training cycle and program, reuse batch settings, and enroll learners in bulk.</span></li>
            <li><strong>Teach and track attendance</strong><span>Schedule batch sessions and publish course lessons learners can open on their phones.</span></li>
            <li><strong>Assess progress</strong><span>Collect written coursework, run timed quizzes, and review results in the gradebook.</span></li>
          </ol>
          <div class="audience-actions"><a class="button secondary" href="/register/coaching-institute">Create an institute workspace</a><a href="/demo/coaching">Explore the institute sample</a></div>
        </article>
      </div>
    </section>

    <section class="product-section" aria-labelledby="product-title">
      <div class="wrap product-inner">
        <div class="product-content" data-reveal>
          <h2 id="product-title">From the register to the lesson.</h2>
          <p>Teachers mark attendance for their assigned batches. Learners pick up where they left off in a course, even on a phone.</p>
          <a class="button secondary" href="/demo/coaching/attendance">Explore sample attendance <span aria-hidden="true">↗</span></a>
        </div>
        <figure class="product-preview" data-reveal>
          <div class="preview-stage">
            <a href="/previews/institute-attendance.jpg" class="desktop-shot" data-preview-title="Batch attendance">
              <span class="screen-bar" aria-hidden="true"><span></span><span></span><span></span></span>
              <img src="/previews/institute-attendance.jpg" width="1179" height="906" alt="Batch attendance register showing four sample learners in the Morning batch">
            </a>
            <a href="/previews/learner-course.jpg" class="mobile-shot" data-preview-title="Mobile learning">
              <img src="/previews/learner-course.jpg" width="531" height="840" alt="Mobile course workspace showing an algebra lesson and one of three lessons complete">
            </a>
          </div>
          <figcaption>EduVerse product screens with sample data. Select a screen to enlarge it.</figcaption>
        </figure>
      </div>
    </section>

    <section class="roles-section" id="roles" aria-labelledby="roles-title">
      <div class="wrap roles-inner">
        <div class="section-heading" data-reveal><h2 id="roles-title">The workspace by role</h2><p>See what administrators, instructors, learners, and guardians can do.</p></div>
        <div class="role-list" aria-label="Explore EduVerse by role">
          <a href="#role-admin">Administrators</a><a href="#role-teacher">Teachers</a><a href="#role-student">Students</a><a href="#role-guardian">Guardians</a>
        </div>
        <div class="role-panels">
          <article class="role-panel" id="role-admin"><div><h3>Manage academic records</h3><p>Review admissions, organize academic years and classes, and publish report cards with the school’s grading scale.</p></div><div class="role-example"><b>Admissions review</b><span>New application</span><span>Review documents</span><span>Enroll in class</span></div></article>
          <article class="role-panel" id="role-teacher"><div><h3>Lead the day’s classes</h3><p>Mark attendance for assigned sections, publish course lessons, and review assignments and exam results.</p></div><div class="role-example"><b>Today’s classroom</b><span>Mark section attendance</span><span>Publish a lesson</span><span>Review exam results</span></div></article>
          <article class="role-panel" id="role-student"><div><h3>Keep track of your learning</h3><p>Continue an enrolled course, submit assignments, take quizzes, and see your results in one place.</p></div><div class="role-example"><b>My learning</b><span>Continue a lesson</span><span>Submit an assignment</span><span>View my report card</span></div></article>
          <article class="role-panel" id="role-guardian"><div><h3>See your child’s progress</h3><p>Check attendance, academic results, and fee records according to the access your school grants.</p></div><div class="role-example"><b>Family portal</b><span>Check attendance</span><span>Read a published report card</span><span>Review fee invoices</span></div></article>
        </div>
      </div>
    </section>

    <section class="wrap trust-section" aria-labelledby="trust-title">
      <div class="section-heading">
        <h2 id="trust-title">You control who sees each record</h2>
        <p>See how access works before you add learner information.</p>
      </div>
      <div class="trust-grid">
        <article><h3>Teachers see assigned classes</h3><p>Attendance access follows the teacher’s assigned section and subject.</p><a href="/demo/school/attendance">See a sample attendance register</a></article>
        <article><h3>Owners choose what families see</h3><p>Grant attendance, results, and fee access separately for each linked learner.</p><a href="/demo/school/access">See example family permissions</a></article>
        <article><h3>Workspace sharing is opt-in</h3><p>Owners can share learner, batch, and course counts with another workspace and revoke access later.</p></article>
      </div>
    </section>

    <section class="wrap product-questions" id="product-questions" aria-labelledby="questions-title">
      <div class="section-heading"><h2 id="questions-title">Questions about EduVerse</h2><p>Who it supports, what is available, and how learning works.</p></div>
      <div class="help-list">
        <?php foreach ($productFaqs as $faq): ?>
        <details><summary><?= esc($faq['question']) ?></summary><p><?= esc($faq['answer']) ?></p></details>
        <?php endforeach; ?>
      </div>
    </section>
    <section class="wrap help-section" id="getting-started" aria-labelledby="help-title">
      <div class="section-heading"><h2 id="help-title">Getting started</h2></div>
      <ol class="setup-steps">
        <li><h3>Explore a sample</h3><p>Get a feel for attendance, learning, and fees with fictional records.</p><a href="/demo">Open the sample workspace</a></li>
        <li><h3>Create your workspace</h3><p>Choose a school, coaching institute, or training center. Set a workspace slug that people will use to sign in.</p><a href="/register">Open workspace registration</a></li>
        <li><h3>Set up your first class or batch</h3><p>Start with an academic year or training cycle. Add your class or batch, then enroll learners and assign teachers.</p></li>
      </ol>
      <div class="help-list">
        <details><summary>Should I create a workspace or sign in?</summary><p>Owners can create a workspace for their school, coaching institute, or training center. If your institution already uses EduVerse, use the account it provided and <a href="/sign-in">sign in</a>.</p></details>
        <details><summary>Where do I find my workspace slug?</summary><p>Your workspace slug is the short identifier your institution assigned to its EduVerse workspace. Ask your institution’s administrator for the exact spelling.</p></details>
        <details><summary>How do I apply for admission?</summary><p>Ask your institution for its admission link. Use it to apply and check the status of your application.</p></details>
      </div>
    </section>
    <section class="wrap closing-section" aria-labelledby="start-title" data-reveal>
      <div><h2 id="start-title">Set up your workspace</h2><p>Choose School, Coaching Institute, or Training Center during registration.</p></div>
      <a class="button primary" href="/register">Create a workspace</a>
    </section>
  </main>
  <footer class="site-footer"><div class="wrap footer-inner"><a class="wordmark" href="/"><span class="logo" aria-hidden="true">e</span><span>eduverse<span class="accent">.ai</span></span></a><a class="sign-in" href="/sign-in">Sign in</a></div></footer>
  <dialog class="preview-dialog" aria-labelledby="preview-title">
    <div class="preview-dialog-bar">
      <h2 id="preview-title"></h2>
      <form method="dialog"><button type="submit" autofocus>Close preview</button></form>
    </div>
    <img alt="">
  </dialog>
</body>
</html>
