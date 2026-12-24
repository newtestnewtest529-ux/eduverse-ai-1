<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>School report card</title>
    <style>
        @page { margin: 38pt 36pt 48pt; }
        body { color: #183653; font: 10pt/1.45 "DejaVu Sans", sans-serif; }
        h1 { font-size: 23pt; margin: 0 0 5pt; }
        h2 { font-size: 13pt; margin: 19pt 0 7pt; page-break-after: avoid; }
        p { margin: 0 0 6pt; overflow-wrap: break-word; }
        .masthead { border-top: 5pt solid #23857e; border-bottom: 1pt solid #cddbe6; padding: 12pt 0; }
        .institution { color: #166963; font-weight: bold; }
        .muted { color: #43586c; }
        .details { margin-top: 14pt; }
        table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        thead { display: table-header-group; }
        th, td { padding: 7pt; border-bottom: 1pt solid #dbe5ed; text-align: left; vertical-align: top; overflow-wrap: break-word; }
        th { font-size: 9pt; background: #eaf2f8; }
        .number { text-align: right; }
        .comments { white-space: pre-wrap; }
    </style>
</head>
<body>
    <div class="masthead">
        <p class="institution"><?= esc($report['institution']) ?></p>
        <h1>School report card</h1>
        <?php if ($report['view'] === 'published'): ?>
            <p><strong>Published report / Version <?= (int) $report['publication']['version_number'] ?></strong></p>
            <p class="muted"><?= esc($report['publication']['reference']) ?> &nbsp;|&nbsp; <?= esc($report['publication']['published_at']) ?> UTC</p>
        <?php else: ?>
            <p class="muted">Live preview</p>
        <?php endif ?>
    </div>
    <div class="details">
        <p><strong>Student</strong> &nbsp;<?= esc($report['student']['display_name']) ?></p>
        <p><strong>Student number</strong> &nbsp;<?= esc($report['student']['student_number']) ?></p>
        <p><strong>Academic year</strong> &nbsp;<?= esc($report['year']['name']) ?> &nbsp;
            <span class="muted"><?= esc($report['year']['starts_on']) ?> to <?= esc($report['year']['ends_on']) ?></span></p>
    </div>
    <?php if (isset($report['attendance'])): ?>
        <h2>Attendance</h2>
        <table aria-label="Attendance totals">
            <thead><tr><th>Sessions marked</th><th>Present</th><th>Late</th><th>Absent</th><th>Excused</th></tr></thead>
            <tbody><tr>
                <?php foreach (['total', 'present', 'late', 'absent', 'excused'] as $status): ?>
                    <td><?= (int) $report['attendance'][$status] ?></td>
                <?php endforeach ?>
            </tr></tbody>
        </table>
    <?php endif ?>
    <?php if (isset($report['exams'])): ?>
        <?php $graded = !empty($report['graded']); ?>
        <h2>School exam results</h2>
        <?php if ($report['exams'] === []): ?>
            <p class="muted">No finalized exam results.</p>
        <?php else: ?>
            <table aria-label="Finalized school exams">
                <thead><tr>
                    <th style="width:17%">Section</th><th style="width:15%">Subject</th><th style="width:23%">Exam</th>
                    <?php if ($graded): ?>
                        <th class="number">Score / max</th><th class="number">Finalized attempts</th><th>Grade</th>
                    <?php else: ?>
                        <th class="number">Best score</th><th class="number">Possible points</th><th class="number">Finalized attempts</th>
                    <?php endif ?>
                </tr></thead>
                <tbody>
                    <?php foreach ($report['exams'] as $exam): ?>
                        <tr>
                            <td><?= esc($exam['class_name'] . ' / ' . $exam['section_name']) ?></td>
                            <td><?= esc($exam['subject']) ?></td>
                            <td><?= esc($exam['title']) ?></td>
                            <?php if ($graded): ?>
                                <td class="number"><?= esc($exam['best_score']) ?> / <?= esc($exam['possible_points']) ?></td>
                            <?php else: ?>
                                <td class="number"><?= esc($exam['best_score']) ?></td>
                                <td class="number"><?= esc($exam['possible_points']) ?></td>
                            <?php endif ?>
                            <td class="number"><?= (int) $exam['finalized_attempts'] ?></td>
                            <?php if ($graded): ?><td><?= esc($exam['grade'] ?? '') ?></td><?php endif ?>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        <?php endif ?>
    <?php endif ?>
    <?php if (isset($report['comments']) && $report['comments'] !== ''): ?>
        <h2>Academic comments</h2>
        <p class="comments"><?= esc($report['comments']) ?></p>
    <?php endif ?>
</body>
</html>
