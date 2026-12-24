<?php
[$label, $workspace, $group, $registration] = $types[$type];
$names = ['Asha Shah', 'Dev Mehta', 'Mira Rao', 'Ravi Singh'];
$course = [
    'school' => ['Math foundations', 'Working with fractions', 'Comparing fractions'],
    'coaching' => ['Mathematics exam preparation', 'Algebra essentials', 'Solving linear equations'],
    'training' => ['Spreadsheet fundamentals', 'Building a clean dataset', 'Sorting and filtering rows'],
][$type];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="Explore a sample school, coaching institute, or training center in EduVerse AI.">
  <title>Sample workspace · EduVerse AI</title>
  <link rel="stylesheet" href="/fonts.css">
  <link rel="stylesheet" href="/landing.css">
</head>
<body>
  <a class="skip" href="#main">Skip to content</a>
  <header class="site-header">
    <div class="wrap header-inner">
      <a class="wordmark" href="/"><span class="logo" aria-hidden="true">e</span><span>eduverse<span class="accent">.ai</span></span></a>
      <nav aria-label="Main navigation"><a href="/#getting-started">Getting started</a></nav>
      <a class="sign-in" href="/sign-in">Sign in</a>
    </div>
  </header>
  <main id="main" tabindex="-1">
    <section class="demo-header" aria-labelledby="demo-title">
      <div class="wrap">
        <h1 id="demo-title">Explore a sample workspace</h1>
        <p>Try attendance, learning, fees, and family access with fictional records. No account required.</p>
        <nav class="demo-nav" aria-label="Sample workspace type">
          <?php foreach ($types as $key => [$typeName]): ?>
            <a href="/demo/<?= esc($key) ?>/<?= esc($active) ?>"<?= $key === $type ? ' aria-current="page"' : '' ?>><?= esc($typeName) ?></a>
          <?php endforeach; ?>
        </nav>
      </div>
    </section>
    <div class="wrap demo-shell">
      <aside class="demo-sidebar">
        <div><p class="eyebrow"><?= esc($label) ?></p><h2><?= esc($workspace) ?></h2><p><?= esc($group) ?></p></div>
        <nav class="demo-nav" aria-label="Sample workspace sections">
          <?php foreach ($views as $key => $name): ?>
            <a href="/demo/<?= esc($type) ?>/<?= esc($key) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= esc($name) ?></a>
          <?php endforeach; ?>
        </nav>
      </aside>
      <section class="demo-panel" aria-labelledby="demo-panel-title">
        <h2 id="demo-panel-title"><?= esc($views[$active]) ?></h2>
        <?php if ($active === 'attendance'): ?>
          <p>See how attendance looks after an assigned teacher marks a scheduled session.</p>
          <dl class="demo-stats">
            <div><dt>Present</dt><dd>2</dd></div><div><dt>Late</dt><dd>1</dd></div><div><dt>Absent</dt><dd>1</dd></div>
          </dl>
          <table class="demo-table">
            <caption>Sample session · <?= esc($group) ?></caption>
            <thead><tr><th scope="col">Learner</th><th scope="col">Attendance</th></tr></thead>
            <tbody>
              <?php foreach (['Present', 'Present', 'Late', 'Absent'] as $index => $status): ?>
                <tr><th scope="row"><?= esc($names[$index]) ?></th><td><?= esc($status) ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php elseif ($active === 'learning'): ?>
          <p><?= esc($course[0]) ?> · 1 of 2 lessons complete</p>
          <details class="demo-record" open><summary><?= esc($course[1]) ?></summary><p>Completed lesson · Asha Shah</p></details>
          <details class="demo-record"><summary><?= esc($course[2]) ?></summary><p>Next lesson · Asha Shah</p></details>
          <details class="demo-record"><summary>View sample quiz result</summary><p>Asha Shah scored 8 out of 10 on the practice quiz.</p></details>
        <?php elseif ($active === 'fees'): ?>
          <p>Review a sample invoice with an offline payment and an outstanding balance.</p>
          <dl class="demo-stats">
            <div><dt>Invoiced</dt><dd>₹2,400</dd></div><div><dt>Paid</dt><dd>₹1,500</dd></div><div><dt>Balance</dt><dd>₹900</dd></div>
          </dl>
          <details class="demo-record"><summary>View sample invoice EV-DEMO-01</summary><p>Course fees · Asha Shah. The office recorded a partial payment of ₹1,500.</p></details>
        <?php else: ?>
          <p>Workspace owners link each guardian to a learner and choose which records they can see.</p>
          <table class="demo-table">
            <caption>Example permissions · Asha Shah’s guardian</caption>
            <thead><tr><th scope="col">Record</th><th scope="col">Guardian access</th></tr></thead>
            <tbody>
              <tr><th scope="row">Attendance</th><td>Allowed</td></tr>
              <tr><th scope="row">Published results</th><td>Allowed</td></tr>
              <tr><th scope="row">Fee invoices</th><td>Requires a fee access grant</td></tr>
            </tbody>
          </table>
        <?php endif; ?>
      </section>
    </div>
    <section class="wrap closing-section" aria-labelledby="demo-start">
      <div><h2 id="demo-start">Set up your own workspace</h2><p>The registration form will open with <?= esc(strtolower($label)) ?> selected.</p></div>
      <a class="button primary" href="/register/<?= esc($registration) ?>">Create a workspace</a>
    </section>
  </main>
  <footer class="site-footer"><div class="wrap footer-inner"><a href="/">EduVerse homepage</a><a class="sign-in" href="/#getting-started">Setup help</a></div></footer>
</body>
</html>
