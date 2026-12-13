<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
requireAuthentication('../examples/login-v2.php');

$db = getDatabaseConnection();
$teacher = getAuthenticatedTeacher();
$basePath = '../';
$pageTitle = 'বিষয় নির্ধারণ | School Admin';
$manageAll = canManageModule('subjects', $teacher) || canManageModule('results', $teacher);
$canManageSubjects = canManageModule('subjects', $teacher);
$sessionYear = trim((string) ($_REQUEST['session_year'] ?? date('Y')));
if (preg_match('/^\d{4}$/', $sessionYear) !== 1) {
    $sessionYear = (string) date('Y');
}
$classes = $manageAll ? schoolClasses($db) : classesVisibleToPanel($db, $teacher, $sessionYear);
$classId = (int) ($_REQUEST['cls'] ?? 0);
$sections = [];
if ($classId > 0) {
    $sections = $manageAll
        ? schoolSections($db, $classId)
        : sectionsVisibleToPanel($db, $classId, $teacher, $sessionYear);
}
$sectionId = studentFilterSectionId($sections, $classId, (int) ($_REQUEST['sections'] ?? 0));
$filterNotice = $classId > 0 ? studentFilterSelectionNotice($sections, $classId, $sectionId) : '';
$selectedClass = null;
$allowedClass = false;
foreach ($classes as $class) {
    if ((int) $class['id'] === $classId) {
        $allowedClass = true;
        $selectedClass = $class;
        break;
    }
}
if ($classId > 0 && !$allowedClass) {
    $classId = 0;
    $sectionId = 0;
    $filterNotice = '';
    $selectedClass = null;
}
$selectedSection = null;
foreach ($sections as $section) {
    if ((int) ($section['id'] ?? 0) === $sectionId) {
        $selectedSection = $section;
        break;
    }
}
$scope = classTeacherScope($db, $teacher, $sessionYear);
$canEdit = $classId > 0 && $filterNotice === '' && (
    $manageAll || classTeacherScopeAllows($scope, $classId, $sectionId)
);
$isSecondaryClass = is_array($selectedClass) && sscIsSecondaryClass($selectedClass);
$isJuniorClass = is_array($selectedClass) && sscIsJuniorClass($selectedClass);
$studyGroupKey = is_array($selectedSection)
    ? sscDetectStudyGroup(
        (string) ($selectedSection['section_name_ban'] ?? ''),
        (string) ($selectedSection['section_name'] ?? '')
    )
    : '';
$templateKey = is_array($selectedClass)
    ? sscTemplateKeyForClass(
        $selectedClass,
        (string) ($selectedSection['section_name_ban'] ?? ''),
        (string) ($selectedSection['section_name'] ?? '')
    )
    : '';
$studyGroupLabel = $studyGroupKey !== '' ? (string) (sscStudyGroups()[$studyGroupKey]['label_bn'] ?? $studyGroupKey) : '';
if ($templateKey === 'junior') {
    $studyGroupLabel = '৬ষ্ঠ–৮ম';
}

$legacyMigratedChoices = 0;
$rosterSync = ['paired' => 0, 'cleared' => 0];
if ($classId > 0 && $sectionId > 0 && $filterNotice === '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $rosterSync = syncRuntimeSubjectRosterGroups($db, $classId, $sectionId);
    $legacyMigratedChoices = migrateLegacyBiologyHigherMathChoices($db, $classId, $sectionId);
}
$sectionCompletenessReport = ($classId > 0 && $filterNotice === '' && $sections !== [])
    ? sscClassDeterminationCompletenessReport($db, $classId, $sessionYear, $sections)
    : [];
$subjects = ($classId > 0 && $filterNotice === '') ? classSubjects($db, $classId, $sectionId) : [];
$groups = [];
foreach ($subjects as $subject) {
    $group = subjectChoiceGroup($subject['choice_group'] ?? '');
    if ($group === '' || $group === fourthSubjectChoiceGroupName()) {
        continue;
    }
    $groups[$group][] = $subject;
}
$fourthCandidates = fourthSubjectCandidates($subjects);
$sectionHasScienceBioHmPair = isScienceBiologyHigherMathFourthPair($fourthCandidates);
if ($fourthCandidates !== []) {
    $groups[fourthSubjectChoiceGroupName()] = $fourthCandidates;
}
$choiceStream = secondaryRosterStream($subjects);
$additionalGroupSubjects = [];
foreach ($subjects as $subject) {
    if (!is_array($subject)) {
        continue;
    }
    $sharedAdditional = subjectIsComputerStudiesPaper($subject)
        || subjectIsArtsCraftsPaper($subject)
        || subjectIsMusicPaper($subject);
    $businessAdditional = $choiceStream === 'business' && (
        subjectIsGeographyPaper($subject) || subjectIsBangladeshGlobalStudiesPaper($subject)
    );
    if ($sharedAdditional || $businessAdditional) {
        $additionalGroupSubjects[] = $subject;
    }
}
if ($choiceStream !== '' && $additionalGroupSubjects !== []) {
    $groups[secondaryAdditionalChoiceGroupName()] = $additionalGroupSubjects;
}
$curriculum = $templateKey !== '' ? sscCurriculumStatus($subjects, $templateKey) : null;
$students = ($classId > 0 && $filterNotice === '')
    ? classSectionStudents($db, $classId, $sectionId, $sessionYear)
    : [];
$choiceMap = studentSubjectChoiceMap(
    $db,
    array_map(static fn (array $student): int => (int) $student['id'], $students),
    $sessionYear
);
$completeness = sscElectiveCompleteness($students, sscRequiredChoiceGroups($groups, $subjects), $choiceMap, $subjects);
$rulesGuide = $templateKey !== '' ? sscNationwideRulesGuide($templateKey) : sscNationwideRulesGuide('');
$conflictCount = 0;
$missingReligion = 0;
$hasReligionPapers = false;
foreach ($subjects as $subject) {
    if (subjectAudienceReligion($subject['audience_religion'] ?? '') !== '') {
        $hasReligionPapers = true;
        break;
    }
}
foreach ($students as $student) {
    $studentId = (int) ($student['id'] ?? 0);
    if (studentFourthPickConflictsWithElective($subjects, $choiceMap[$studentId] ?? [])) {
        $conflictCount++;
    }
    if ($hasReligionPapers && subjectAudienceReligion($student['religion'] ?? '') === '') {
        $missingReligion++;
    }
}
$choiceQuery = static fn (): string => 'subject-choices.php?' . http_build_query([
    'cls' => $classId,
    'sections' => $sectionId,
    'session_year' => $sessionYear,
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? 'save_choices'));
    try {
        if (!$canEdit) {
            throw new RuntimeException('এই শাখার বিষয় নির্ধারণ বদলানোর অনুমতি নেই।');
        }
        if ($action === 'apply_template') {
            if (!$canManageSubjects) {
                throw new RuntimeException('বিষয় টেমপ্লেট বসাতে Subjects ম্যানেজ করার অনুমতি লাগবে।');
            }
            $templateGroup = trim((string) ($_POST['study_group'] ?? $templateKey));
            if ($templateGroup === 'junior') {
                if (!$isJuniorClass) {
                    throw new RuntimeException('জুনিয়র টেমপ্লেট শুধু ৬ষ্ঠ–৮ম শ্রেণীর জন্য।');
                }
            } elseif (!isset(sscStudyGroups()[$templateGroup])) {
                throw new RuntimeException('নবম–দশমে শাখার নাম থেকে বিজ্ঞান/মানবিক/বাণিজ্য গ্রুপ বোঝা যায়নি।');
            } elseif (!$isSecondaryClass) {
                throw new RuntimeException('গ্রুপ টেমপ্লেট শুধু নবম ও দশম শ্রেণীর জন্য।');
            }
            if ($sectionId < 1) {
                throw new RuntimeException('টেমপ্লেট বসাতে একটি শাখা বেছে নিন।');
            }
            $db->beginTransaction();
            $result = sscApplySubjectTemplate($db, $classId, $sectionId, $templateGroup);
            $db->commit();
            $message = $result['added'] > 0
                ? 'টেমপ্লেট থেকে ' . bnDigits((string) $result['added']) . 'টি বিষয় যোগ হয়েছে।'
                : 'টেমপ্লেটের সব বিষয় আগে থেকেই আছে।';
            if ($result['skipped'] > 0 && $result['added'] > 0) {
                $message .= ' আগের ' . bnDigits((string) $result['skipped']) . 'টি অপরিবর্তিত।';
            }
            if (($result['repaired'] ?? 0) > 0) {
                $message .= ' জীববিজ্ঞান/উচ্চতর গণিতের পুরনো পছন্দ-দল সরিয়ে চতুর্থ-বিষয় নিয়মে মিলিয়ে নেওয়া হয়েছে ('
                    . bnDigits((string) $result['repaired']) . 'টি)।';
            }
            if (($result['migrated_choices'] ?? 0) > 0) {
                $message .= ' পুরনো শিক্ষার্থী পছন্দ চতুর্থ বিষয়ে সরিয়ে নেওয়া হয়েছে ('
                    . bnDigits((string) $result['migrated_choices']) . 'টি)।';
            }
            redirectWithMessage($choiceQuery(), 'success', $message);
        }

        if ($groups === []) {
            throw new RuntimeException('এই শাখায় পছন্দের দল নেই। আগে টেমপ্লেট বসান বা Subjects-এ কৃষি শিক্ষা ও গার্হস্থ্য বিজ্ঞান যোগ করুন।');
        }
        $posted = $_POST['choice'] ?? [];
        if (!is_array($posted)) {
            throw new RuntimeException('পছন্দ পাওয়া যায়নি।');
        }
        $studentIds = [];
        foreach ($students as $student) {
            $studentIds[(int) $student['id']] = true;
        }
        $allowedSubjects = [];
        foreach ($groups as $group => $groupSubjects) {
            foreach ($groupSubjects as $subject) {
                $allowedSubjects[$group][(int) $subject['id']] = true;
            }
        }
        $requireComplete = ($isSecondaryClass || $isJuniorClass) && isset($_POST['require_complete']);
        $db->beginTransaction();
        $save = $db->prepare(
            'INSERT INTO student_subject_choices (student_id, session_year, choice_group, class_subject_id)
             VALUES (:student_id, :session_year, :choice_group, :class_subject_id)
             ON DUPLICATE KEY UPDATE class_subject_id = VALUES(class_subject_id)'
        );
        $clear = $db->prepare(
            'DELETE FROM student_subject_choices
             WHERE student_id = :student_id AND session_year = :session_year AND choice_group = :choice_group'
        );
        $groupNames = array_keys($groups);
        $requiredGroupNames = array_keys(sscRequiredChoiceGroups($groups, $subjects));
        $incomplete = 0;
        $fourthGroupName = fourthSubjectChoiceGroupName();
        $fourthConflicts = 0;
        foreach ($studentIds as $studentId => $unused) {
            $row = $posted[$studentId] ?? $posted[(string) $studentId] ?? [];
            if (!is_array($row)) {
                foreach ($requiredGroupNames as $group) {
                    if ($group !== $fourthGroupName) {
                        $incomplete++;
                    }
                }
                $incomplete += sscStudentSecondaryChoicePending($groups, $subjects, []);
                continue;
            }
            $pendingByGroup = [];
            foreach ($groupNames as $index => $group) {
                $pendingByGroup[$group] = (int) ($row[$index] ?? $row[(string) $index] ?? 0);
            }
            $electivePick = 0;
            foreach ($pendingByGroup as $group => $subjectId) {
                if ($group !== $fourthGroupName && $subjectId > 0) {
                    $electivePick = $subjectId;
                    break;
                }
            }
            $fourthPick = (int) ($pendingByGroup[$fourthGroupName] ?? 0);
            // চতুর্থ একটিই। বিজ্ঞানে Bio/HM পছন্দ কৃষি/গার্হস্থ্যের সাথে রাখা যায়—
            // সেটি বলে কোনটি আবশ্যিক; কৃষি/গার্হস্থ্যই অতিরিক্ত। অন্য চতুর্থ পছন্দ সরবে।
            if ($electivePick > 0 && $fourthPick > 0 && !fourthPickIsStreamSignal($subjects, $fourthPick)) {
                $fourthConflicts++;
                $pendingByGroup[$fourthGroupName] = 0;
            }
            $incomplete += sscStudentSecondaryChoicePending($groups, $subjects, $pendingByGroup);
            foreach ($groupNames as $group) {
                $subjectId = (int) ($pendingByGroup[$group] ?? 0);
                $isFourth = $group === $fourthGroupName;
                if ($subjectId < 1) {
                    if (!$isFourth && in_array($group, $requiredGroupNames, true)) {
                        $incomplete++;
                    }
                    $clear->execute([
                        'student_id' => $studentId,
                        'session_year' => $sessionYear,
                        'choice_group' => $group,
                    ]);
                    continue;
                }
                if (!isset($allowedSubjects[$group][$subjectId])) {
                    throw new RuntimeException('একটি পছন্দ এই শাখার বিষয়ের মধ্যে নেই।');
                }
                $save->execute([
                    'student_id' => $studentId,
                    'session_year' => $sessionYear,
                    'choice_group' => $group,
                    'class_subject_id' => $subjectId,
                ]);
            }
        }
        if ($requireComplete && $incomplete > 0) {
            throw new RuntimeException('সব শিক্ষার্থীর সব পছন্দ পূরণ না হলে সেভ হবে না। বাকি: ' . bnDigits((string) $incomplete) . 'টি।');
        }
        $db->commit();
        $message = $incomplete > 0
            ? 'বিষয় নির্ধারণ সেভ হয়েছে। এখনো বাকি ' . bnDigits((string) $incomplete) . 'টি পছন্দ।'
            : 'বিষয় নির্ধারণ সম্পূর্ণ সেভ হয়েছে।';
        if ($fourthConflicts > 0) {
            $message .= ' ' . oneFourthSubjectRuleBn()
                . ' কৃষি/গার্হস্থ্য থাকা ' . bnDigits((string) $fourthConflicts)
                . ' জনের আলাদা চতুর্থ পছন্দ সরানো হয়েছে।';
        }
        redirectWithMessage($choiceQuery(), 'success', $message);
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        redirectWithMessage($choiceQuery(), 'danger', userFacingError($exception));
    }
}

$pageStyles = <<<'CSS'
.choice-hero {
  display: flex; flex-wrap: wrap; gap: .85rem 1.25rem; align-items: flex-start;
  justify-content: space-between; margin-bottom: 1rem;
}
.choice-hero h3 { margin: 0; }
.choice-hero p { margin: .35rem 0 0; max-width: 42rem; }
.choice-badges { display: flex; flex-wrap: wrap; gap: .4rem; }
.choice-badge {
  display: inline-flex; align-items: center; gap: .35rem;
  border-radius: 999px; padding: .35rem .75rem; font-size: .82rem; font-weight: 700;
  background: #e8f2ec; color: #14532d; border: 1px solid #c6ddcf;
}
.choice-badge.is-warn { background: #fff7ed; color: #9a3412; border-color: #fdba74; }
.choice-badge.is-muted { background: #f3f4f6; color: #4b5563; border-color: #e5e7eb; }
.choice-badge.is-ok { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
.choice-rules {
  margin-bottom: 1rem; border-left: 4px solid #1f8a4c;
  background: linear-gradient(90deg, rgba(31,138,76,.08), transparent);
}
.choice-rules p { margin: 0; }
.choice-complete-meter {
  display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center;
  margin-bottom: .85rem; font-size: .92rem;
}
.choice-complete-bar {
  flex: 1 1 12rem; height: .55rem; border-radius: 999px;
  background: #e5e7eb; overflow: hidden; min-width: 8rem;
}
.choice-complete-bar > span {
  display: block; height: 100%; background: #1f8a4c; border-radius: inherit;
}
.choice-curriculum { margin-bottom: 1rem; }
.choice-curriculum-grid {
  display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: .75rem;
}
.choice-curriculum-card {
  border: 1px solid var(--bs-border-color); border-radius: .95rem; padding: .85rem 1rem;
  background: var(--bs-body-bg); min-height: 100%;
}
.choice-curriculum-card h5 { font-size: .92rem; margin: 0 0 .55rem; }
.choice-curriculum-card ul { margin: 0; padding-left: 1.1rem; }
.choice-curriculum-card li { margin-bottom: .2rem; }
.choice-curriculum-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .85rem; }
.choice-toolbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; margin-bottom: 1rem; }
.choice-search { flex: 1 1 16rem; }
.choice-panel { margin-bottom: 1.25rem; }
.choice-panel h4 { font-size: 1rem; margin: 0 0 .75rem; }
.choice-stats { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: .85rem; }
.choice-stat {
  border: 1px solid var(--bs-border-color);
  background: var(--bs-body-bg);
  color: var(--bs-body-color);
  border-radius: 999px;
  padding: .3rem .85rem .3rem .35rem;
  display: inline-flex;
  align-items: center;
  gap: .55rem;
  font-weight: 600;
  max-width: 100%;
  white-space: normal;
  overflow-wrap: break-word;
  line-height: 1.35;
  text-align: start;
}
button.choice-stat { cursor: pointer; }
button.choice-stat:hover { border-color: var(--pick, var(--bs-primary)); }
.choice-stat strong, .choice-pending strong {
  min-width: 1.8rem;
  height: 1.8rem;
  padding: 0 .4rem;
  border-radius: 999px;
  display: inline-grid;
  place-items: center;
  background: var(--pick, var(--bs-secondary));
  color: #fff;
  font-size: .85rem;
}
.choice-pending strong { background: #6c757d; }
.choice-row {
  display: grid;
  grid-template-columns: 4.25rem minmax(0, 1fr) auto;
  gap: .75rem;
  align-items: center;
  padding: .7rem .85rem;
  border: 1px solid var(--bs-border-color);
  border-radius: .95rem;
  background: var(--bs-body-bg);
  margin-bottom: .5rem;
}
.choice-row.is-open { background: rgba(232, 163, 23, .16); }
.choice-roll { font-weight: 700; font-variant-numeric: tabular-nums; color: var(--bs-secondary-color); }
.choice-name { font-weight: 600; min-width: 0; }
.choice-picks { display: flex; flex-wrap: wrap; gap: .4rem; justify-content: flex-end; min-width: 0; }
.choice-pick {
  border: 1px solid var(--bs-border-color);
  background: transparent;
  color: var(--bs-body-color);
  border-radius: 999px;
  padding: .45rem .9rem;
  font-weight: 600;
  min-height: 2.6rem;
  max-width: 100%;
  white-space: normal;
  overflow-wrap: break-word;
  line-height: 1.35;
  text-align: start;
}
.choice-pick.is-on { background: var(--pick, var(--bs-primary)); border-color: var(--pick, var(--bs-primary)); color: #fff; }
.choice-savebar {
  position: sticky;
  bottom: .75rem;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: .75rem;
  padding: .75rem 1rem;
  border-radius: 1rem;
  background: var(--bs-body-bg);
  border: 1px solid var(--bs-border-color);
  box-shadow: 0 10px 28px rgba(0, 0, 0, .08);
}
.choice-panel[data-science-bio-hm="1"] .choice-row {
  grid-template-columns: 4.25rem minmax(0, 1fr);
  align-items: start;
}
.choice-panel[data-science-bio-hm="1"] .choice-picks {
  grid-column: 1 / -1;
  justify-content: stretch;
}
.choice-panel[data-science-bio-hm="1"] .choice-pick {
  flex: 1 1 16rem;
  border-radius: .8rem;
  padding: .55rem .85rem;
}
.choice-panel[data-science-bio-hm="1"] .choice-stat {
  border-radius: .8rem;
}
.science-choice {
  display: grid;
  grid-template-columns: 4.25rem minmax(7rem, 1fr) minmax(18rem, 2.2fr);
  gap: .7rem .85rem;
  align-items: start;
  padding: .75rem .85rem;
  border: 1px solid var(--bs-border-color);
  border-radius: .95rem;
  background: var(--bs-body-bg);
  margin-bottom: .5rem;
}
.science-choice-steps { display: grid; gap: .45rem; min-width: 0; }
.science-choice-step { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; }
.science-choice-label {
  min-width: 4.6rem;
  font-size: .78rem;
  font-weight: 700;
  color: var(--bs-secondary-color);
}
.science-choice .choice-pick {
  border-radius: .7rem;
  min-height: 2.35rem;
  padding: .4rem .75rem;
}
.science-choice-summary { margin: .15rem 0 0; font-size: .82rem; }
@media (max-width: 700px) {
  .choice-row { grid-template-columns: 3rem minmax(0, 1fr); }
  .choice-picks { grid-column: 1 / -1; }
  .choice-pick { flex: 1 1 8rem; }
  .choice-stat { width: 100%; }
  .choice-panel[data-science-bio-hm="1"] .choice-row { grid-template-columns: 3rem minmax(0, 1fr); }
  .choice-panel[data-science-bio-hm="1"] .choice-pick { flex: 1 1 100%; }
  .science-choice { grid-template-columns: 3rem minmax(0, 1fr); }
  .science-choice-steps { grid-column: 1 / -1; }
  .science-choice .choice-pick { flex: 1 1 calc(50% - .35rem); }
}
CSS;

$pageScripts = [<<<'JS'
function paintChoiceGroup(group) {
  const inputs = document.querySelectorAll('input[data-choice-group="' + group + '"]');
  const counts = {};
  let pending = 0;
  let defaults = 0;
  inputs.forEach((input) => {
    const value = input.value;
    const optional = input.dataset.choiceOptional === '1';
    const row = input.closest('[data-choice-row]');
    row?.querySelectorAll('[data-pick][data-choice-group="' + group + '"]').forEach((button) => {
      const on = value !== '' && button.dataset.pick === value;
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    if (value === '') {
      if (optional) defaults += 1;
      else pending += 1;
    } else {
      counts[value] = (counts[value] || 0) + 1;
    }
    const open = Array.from(row?.querySelectorAll('input[data-choice-group]') || []).some((field) => (
      field.value === '' && field.dataset.choiceOptional !== '1'
    ));
    row?.classList.toggle('is-open', open);
  });
  document.querySelectorAll('[data-choice-panel][data-group="' + group + '"] [data-count-for]').forEach((node) => {
    node.textContent = String(counts[node.dataset.countFor] || 0);
  });
  const pendingNode = document.querySelector('[data-pending-for="' + group + '"]');
  if (pendingNode) pendingNode.textContent = String(pending);
  const defaultNode = document.querySelector('[data-default-for="' + group + '"]');
  if (defaultNode) defaultNode.textContent = String(defaults);
}

function panelForGroup(group) {
  return document.querySelector('[data-choice-panel][data-group="' + group + '"]');
}

function clearSiblingFourthConflict(row, activeGroup) {
  if (!(row instanceof HTMLElement)) return;
  const activeInput = row.querySelector('input[data-choice-group="' + activeGroup + '"]');
  if (!(activeInput instanceof HTMLInputElement) || activeInput.value === '') return;
  const activePanel = panelForGroup(activeGroup);
  const activeIsFourth = activeInput.dataset.choiceOptional === '1';
  const activeIsScienceBioHm = !!(activePanel && activePanel.hasAttribute('data-science-bio-hm'));
  const activeIsExclusive = !!(activePanel && activePanel.hasAttribute('data-exclusive-elective'));
  row.querySelectorAll('input[data-choice-group]').forEach((input) => {
    if (!(input instanceof HTMLInputElement) || input === activeInput) return;
    const otherIsFourth = input.dataset.choiceOptional === '1';
    if (activeIsFourth === otherIsFourth || input.value === '') return;
    const otherPanel = panelForGroup(input.dataset.choiceGroup || '');
    const otherIsScienceBioHm = !!(otherPanel && otherPanel.hasAttribute('data-science-bio-hm'));
    const otherIsExclusive = !!(otherPanel && otherPanel.hasAttribute('data-exclusive-elective'));
    // বিজ্ঞান Bio/HM আবশ্যিক সিগন্যাল কৃষি/গার্হস্থ্য অতিরিক্তের সাথে রাখা যায়
    if ((activeIsScienceBioHm && otherIsExclusive) || (activeIsExclusive && otherIsScienceBioHm)) {
      return;
    }
    input.value = '';
    paintChoiceGroup(input.dataset.choiceGroup || '');
  });
}

function scienceBoardIds(board) {
  return {
    bio: board.dataset.bioId || '',
    hm: board.dataset.hmId || '',
    fourth: board.dataset.fourthGroup || '',
    elective: board.dataset.electiveGroup || '',
    additional: board.dataset.additionalGroup || '',
  };
}

function scienceRowState(row, ids) {
  const fourth = row.querySelector('input[data-choice-group="' + ids.fourth + '"]');
  const elective = ids.elective ? row.querySelector('input[data-choice-group="' + ids.elective + '"]') : null;
  const additional = ids.additional ? row.querySelector('input[data-choice-group="' + ids.additional + '"]') : null;
  const fourthValue = fourth instanceof HTMLInputElement ? fourth.value : '';
  const electiveValue = elective instanceof HTMLInputElement ? elective.value : '';
  const additionalValue = additional instanceof HTMLInputElement ? additional.value : '';
  const core = fourthValue === ids.bio ? 'hm' : 'bio';
  let extra = core === 'hm' ? 'bio' : 'hm';
  if (additionalValue !== '') extra = additionalValue;
  else if (electiveValue !== '') extra = electiveValue;
  else if (fourthValue === ids.bio) extra = 'bio';
  else if (fourthValue === ids.hm) extra = 'hm';
  return { core, extra, fourth, elective, additional };
}

function writeScienceRow(row, ids, core, extra) {
  const state = scienceRowState(row, ids);
  if (!(state.fourth instanceof HTMLInputElement)) return;
  const extraIsScience = extra === 'bio' || extra === 'hm' || extra === ids.bio || extra === ids.hm;
  const extraIsElective = state.elective instanceof HTMLInputElement
    && !!row.querySelector('[data-extra-agri="1"][data-extra-id="' + String(extra) + '"]');
  if (state.additional instanceof HTMLInputElement) {
    state.additional.value = extraIsScience || extraIsElective ? '' : String(extra);
  }
  if (state.elective instanceof HTMLInputElement) {
    state.elective.value = extraIsScience || !extraIsElective ? '' : String(extra);
  }
  if (extraIsScience) {
    const extraCore = extra === 'bio' || extra === ids.bio ? 'bio' : 'hm';
    state.fourth.value = extraCore === 'hm' ? ids.hm : ids.bio;
    if (core === 'bio' && extraCore === 'hm') state.fourth.value = ids.hm;
    if (core === 'hm' && extraCore === 'bio') state.fourth.value = ids.bio;
  } else {
    state.fourth.value = core === 'hm' ? ids.bio : ids.hm;
  }
}

function paintScienceBoard(board) {
  if (!(board instanceof HTMLElement)) return;
  const ids = scienceBoardIds(board);
  const counts = { coreBio: 0, coreHm: 0, extraHm: 0, extraBio: 0 };
  board.querySelectorAll('[data-science-choice]').forEach((row) => {
    if (!(row instanceof HTMLElement)) return;
    const state = scienceRowState(row, ids);
    if (state.core === 'hm') counts.coreHm += 1;
    else counts.coreBio += 1;
    if (state.extra === 'hm' || state.extra === ids.hm) counts.extraHm += 1;
    if (state.extra === 'bio' || state.extra === ids.bio) counts.extraBio += 1;
    row.querySelectorAll('[data-science-core]').forEach((button) => {
      const on = button.getAttribute('data-science-core') === state.core;
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    row.querySelectorAll('[data-science-extra]').forEach((button) => {
      const extra = button.getAttribute('data-science-extra') || '';
      const extraId = button.getAttribute('data-extra-id') || '';
      const forCore = button.getAttribute('data-extra-for') || '';
      const visible = forCore === '' || forCore === state.core;
      button.hidden = !visible;
      const on = visible && (
        (extra === 'bio' && (state.extra === 'bio' || state.extra === ids.bio))
        || (extra === 'hm' && (state.extra === 'hm' || state.extra === ids.hm))
        || (extraId !== '' && extraId === state.extra)
      );
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    const summary = row.querySelector('[data-science-summary]');
    if (summary) {
      const coreName = state.core === 'hm' ? 'উচ্চতর গণিত' : 'জীববিজ্ঞান';
      let extraName = state.core === 'hm' ? 'জীববিজ্ঞান' : 'উচ্চতর গণিত';
      const extraButton = row.querySelector('[data-science-extra].is-on');
      if (extraButton) extraName = extraButton.textContent.trim();
      summary.textContent = 'আবশ্যিক: ' + coreName + ' · অতিরিক্ত: ' + extraName;
    }
  });
  board.querySelectorAll('[data-science-count]').forEach((node) => {
    const key = node.getAttribute('data-science-count') || '';
    node.textContent = String(counts[key] || 0);
  });
}

function applyScienceChoice(row, core, extra) {
  const board = row.closest('[data-science-choice-board]');
  if (!(board instanceof HTMLElement)) return;
  const ids = scienceBoardIds(board);
  if (extra === core || extra === (core === 'bio' ? ids.bio : ids.hm)) {
    extra = core === 'bio' ? 'hm' : 'bio';
  }
  writeScienceRow(row, ids, core, extra);
  paintScienceBoard(board);
}

document.querySelectorAll('[data-science-choice-board]').forEach((board) => paintScienceBoard(board));

document.addEventListener('click', (event) => {
  const target = event.target;
  if (!(target instanceof Element)) return;
  const scienceButton = target.closest('[data-science-core], [data-science-extra], [data-science-fill]');
  if (scienceButton instanceof HTMLButtonElement) {
    const board = scienceButton.closest('[data-science-choice-board]');
    if (!(board instanceof HTMLElement)) return;
    const ids = scienceBoardIds(board);
    if (scienceButton.dataset.scienceFill) {
      const fill = scienceButton.dataset.scienceFill;
      board.querySelectorAll('[data-science-choice]').forEach((row) => {
        if (!(row instanceof HTMLElement)) return;
        const state = scienceRowState(row, ids);
        if (fill === 'core-bio' || fill === 'core-hm') {
          const core = fill === 'core-hm' ? 'hm' : 'bio';
          const extra = state.extra === core || state.extra === (core === 'bio' ? ids.bio : ids.hm)
            ? (core === 'bio' ? 'hm' : 'bio')
            : state.extra;
          writeScienceRow(row, ids, core, extra);
          return;
        }
        const extra = fill === 'extra-bio' ? 'bio' : fill === 'extra-hm' ? 'hm' : (scienceButton.dataset.extraId || '');
        const core = extra === 'bio' ? 'hm' : extra === 'hm' ? 'bio' : state.core;
        writeScienceRow(row, ids, core, extra);
      });
      paintScienceBoard(board);
      return;
    }
    const row = scienceButton.closest('[data-science-choice]');
    if (!(row instanceof HTMLElement)) return;
    const state = scienceRowState(row, ids);
    if (scienceButton.dataset.scienceCore) {
      applyScienceChoice(row, scienceButton.dataset.scienceCore, state.extra);
      return;
    }
    const extra = scienceButton.dataset.scienceExtra || '';
    const core = extra === 'bio' ? 'hm' : extra === 'hm' ? 'bio' : state.core;
    applyScienceChoice(row, core, extra === 'bio' || extra === 'hm' ? extra : (scienceButton.dataset.extraId || extra));
    return;
  }
  const pick = target.closest('[data-pick]');
  if (pick instanceof HTMLButtonElement) {
    const row = pick.closest('[data-choice-row]');
    const input = row?.querySelector('input[data-choice-group="' + pick.dataset.choiceGroup + '"]');
    if (!(input instanceof HTMLInputElement) || !pick.dataset.choiceGroup) return;
    input.value = input.value === pick.dataset.pick ? '' : (pick.dataset.pick || '');
    paintChoiceGroup(pick.dataset.choiceGroup);
    clearSiblingFourthConflict(row, pick.dataset.choiceGroup);
    return;
  }
  const fill = target.closest('[data-fill-value]');
  if (!(fill instanceof HTMLButtonElement) || !fill.dataset.fillGroup) return;
  document.querySelectorAll('input[data-choice-group="' + fill.dataset.fillGroup + '"]').forEach((input) => {
    if (!(input instanceof HTMLInputElement)) return;
    input.value = fill.dataset.fillValue || '';
    const row = input.closest('[data-choice-row]');
    clearSiblingFourthConflict(row, fill.dataset.fillGroup || '');
  });
  paintChoiceGroup(fill.dataset.fillGroup);
});

function humanitiesBoardIds(board) {
  return {
    civics: board.dataset.civicsId || '',
    economics: board.dataset.economicsId || '',
    fourth: board.dataset.fourthGroup || '',
    elective: board.dataset.electiveGroup || '',
    additional: board.dataset.additionalGroup || '',
  };
}

function paintHumanitiesBoard(board) {
  if (!(board instanceof HTMLElement)) return;
  const ids = humanitiesBoardIds(board);
  board.querySelectorAll('[data-humanities-choice]').forEach((row) => {
    if (!(row instanceof HTMLElement)) return;
    const fourth = row.querySelector('input[data-choice-group="' + ids.fourth + '"]');
    const elective = ids.elective ? row.querySelector('input[data-choice-group="' + ids.elective + '"]') : null;
    const additional = ids.additional ? row.querySelector('input[data-choice-group="' + ids.additional + '"]') : null;
    const fourthValue = fourth instanceof HTMLInputElement ? fourth.value : '';
    const electiveValue = elective instanceof HTMLInputElement ? elective.value : '';
    const additionalValue = additional instanceof HTMLInputElement ? additional.value : '';
    const core = fourthValue === ids.civics ? 'economics' : 'civics';
    let extra = core === 'economics' ? 'civics' : 'economics';
    if (additionalValue !== '') extra = additionalValue;
    else if (electiveValue !== '') extra = electiveValue;
    else if (fourthValue === ids.civics) extra = 'civics';
    else if (fourthValue === ids.economics) extra = 'economics';
    row.querySelectorAll('[data-humanities-core]').forEach((button) => {
      const on = button.getAttribute('data-humanities-core') === core;
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    row.querySelectorAll('[data-humanities-extra]').forEach((button) => {
      const kind = button.getAttribute('data-humanities-extra') || '';
      const extraId = button.getAttribute('data-extra-id') || '';
      const forCore = button.getAttribute('data-extra-for') || '';
      const visible = forCore === '' || forCore === core;
      button.hidden = !visible;
      const on = visible && (
        (kind === 'civics' && (extra === 'civics' || extra === ids.civics))
        || (kind === 'economics' && (extra === 'economics' || extra === ids.economics))
        || (extraId !== '' && extraId === extra)
      );
      button.classList.toggle('is-on', on);
      button.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    const summary = row.querySelector('[data-humanities-summary]');
    if (summary) {
      const coreName = core === 'economics' ? 'অর্থনীতি' : 'পৌরনীতি';
      let extraName = core === 'economics' ? 'পৌরনীতি' : 'অর্থনীতি';
      const extraButton = row.querySelector('[data-humanities-extra].is-on');
      if (extraButton) extraName = extraButton.textContent.trim();
      summary.textContent = 'গ্রুপ: ' + coreName + ' · অতিরিক্ত: ' + extraName;
    }
  });
}

function writeHumanitiesRow(row, ids, core, extra) {
  const fourth = row.querySelector('input[data-choice-group="' + ids.fourth + '"]');
  const elective = ids.elective ? row.querySelector('input[data-choice-group="' + ids.elective + '"]') : null;
  const additional = ids.additional ? row.querySelector('input[data-choice-group="' + ids.additional + '"]') : null;
  if (!(fourth instanceof HTMLInputElement)) return;
  const extraIsPair = extra === 'civics' || extra === 'economics' || extra === ids.civics || extra === ids.economics;
  const extraIsElective = !!row.querySelector('[data-extra-agri="1"][data-extra-id="' + String(extra) + '"]');
  if (additional instanceof HTMLInputElement) additional.value = extraIsPair || extraIsElective ? '' : String(extra);
  if (elective instanceof HTMLInputElement) elective.value = extraIsElective ? String(extra) : '';
  if (extraIsPair) {
    const extraCore = extra === 'civics' || extra === ids.civics ? 'civics' : 'economics';
    fourth.value = extraCore === 'civics' ? ids.civics : ids.economics;
    if (core === 'civics' && extraCore === 'economics') fourth.value = ids.economics;
    if (core === 'economics' && extraCore === 'civics') fourth.value = ids.civics;
  } else {
    fourth.value = core === 'economics' ? ids.civics : '';
  }
}

document.querySelectorAll('[data-humanities-choice-board]').forEach((board) => paintHumanitiesBoard(board));

document.addEventListener('click', (event) => {
  const target = event.target;
  if (!(target instanceof Element)) return;
  const humanitiesButton = target.closest('[data-humanities-core], [data-humanities-extra]');
  if (humanitiesButton instanceof HTMLButtonElement) {
    const board = humanitiesButton.closest('[data-humanities-choice-board]');
    const row = humanitiesButton.closest('[data-humanities-choice]');
    if (!(board instanceof HTMLElement) || !(row instanceof HTMLElement)) return;
    const ids = humanitiesBoardIds(board);
    const fourth = row.querySelector('input[data-choice-group="' + ids.fourth + '"]');
    const elective = ids.elective ? row.querySelector('input[data-choice-group="' + ids.elective + '"]') : null;
    const additional = ids.additional ? row.querySelector('input[data-choice-group="' + ids.additional + '"]') : null;
    const fourthValue = fourth instanceof HTMLInputElement ? fourth.value : '';
    const electiveValue = elective instanceof HTMLInputElement ? elective.value : '';
    const additionalValue = additional instanceof HTMLInputElement ? additional.value : '';
    const coreNow = fourthValue === ids.civics ? 'economics' : 'civics';
    let extraNow = coreNow === 'economics' ? 'civics' : 'economics';
    if (additionalValue !== '') extraNow = additionalValue;
    else if (electiveValue !== '') extraNow = electiveValue;
    else if (fourthValue === ids.civics) extraNow = 'civics';
    if (humanitiesButton.dataset.humanitiesCore) {
      const core = humanitiesButton.dataset.humanitiesCore;
      const extra = extraNow === core || extraNow === (core === 'civics' ? ids.civics : ids.economics)
        ? (core === 'civics' ? 'economics' : 'civics')
        : extraNow;
      writeHumanitiesRow(row, ids, core, extra);
      paintHumanitiesBoard(board);
      return;
    }
    const extra = humanitiesButton.dataset.humanitiesExtra || '';
    const core = extra === 'civics' ? 'economics' : extra === 'economics' ? 'civics' : coreNow;
    writeHumanitiesRow(row, ids, core, extra === 'civics' || extra === 'economics' ? extra : (humanitiesButton.dataset.extraId || extra));
    paintHumanitiesBoard(board);
    return;
  }
  const businessButton = target.closest('[data-business-extra]');
  if (!(businessButton instanceof HTMLButtonElement)) return;
  const board = businessButton.closest('[data-business-choice-board]');
  const row = businessButton.closest('[data-business-choice]');
  if (!(board instanceof HTMLElement) || !(row instanceof HTMLElement)) return;
  const extraId = businessButton.dataset.businessExtra || '';
  const elective = board.dataset.electiveGroup ? row.querySelector('input[data-choice-group="' + board.dataset.electiveGroup + '"]') : null;
  const additional = board.dataset.additionalGroup ? row.querySelector('input[data-choice-group="' + board.dataset.additionalGroup + '"]') : null;
  const fourth = board.dataset.fourthGroup ? row.querySelector('input[data-choice-group="' + board.dataset.fourthGroup + '"]') : null;
  if (elective instanceof HTMLInputElement) elective.value = businessButton.dataset.extraAgri === '1' ? extraId : '';
  if (additional instanceof HTMLInputElement) additional.value = businessButton.dataset.extraAgri === '1' ? '' : extraId;
  if (fourth instanceof HTMLInputElement) fourth.value = '';
  row.querySelectorAll('[data-business-extra]').forEach((button) => {
    const on = button.getAttribute('data-business-extra') === extraId;
    button.classList.toggle('is-on', on);
    button.setAttribute('aria-pressed', on ? 'true' : 'false');
  });
  const summary = row.querySelector('[data-business-summary]');
  if (summary) summary.textContent = 'অতিরিক্ত: ' + businessButton.textContent.trim();
});

document.addEventListener('input', (event) => {
  const search = event.target;
  if (!(search instanceof HTMLInputElement) || search.dataset.choiceSearch === undefined) return;
  const query = search.value.trim().toLowerCase();
  document.querySelectorAll('[data-choice-row]').forEach((row) => {
    if (!(row instanceof HTMLElement)) return;
    row.hidden = query !== '' && !(row.dataset.search || '').toLowerCase().includes(query);
  });
});
JS];

include __DIR__ . '/../includes/layout-head.php';
?>
        <div class="app-content-header">
          <div class="container-fluid choice-hero">
            <div>
              <h3>বিষয় নির্ধারণ</h3>
              <p class="text-secondary"><?= h(oneFourthSubjectRuleBn()) ?> ধর্ম অটো। নবম–দশমে অতিরিক্ত বিষয় একটিই। গ্রুপ বিষয় অতিরিক্ত হয় না।</p>
            </div>
            <div class="choice-badges">
              <?php if ($isJuniorClass): ?>
                <span class="choice-badge">৬ষ্ঠ–৮ম মোড</span>
              <?php elseif ($isSecondaryClass): ?>
                <span class="choice-badge">নবম–দশম মোড</span>
              <?php endif; ?>
              <?php if ($studyGroupLabel !== ''): ?>
                <span class="choice-badge">টেমপ্লেট: <?= h($studyGroupLabel) ?></span>
              <?php elseif ($isSecondaryClass && $classId > 0 && $sectionId > 0): ?>
                <span class="choice-badge is-warn">শাখায় গ্রুপ নাম নেই</span>
              <?php elseif ($classId > 0 && $sectionId > 0): ?>
                <span class="choice-badge is-muted">ম্যানুয়াল বিষয় তালিকা</span>
              <?php else: ?>
                <span class="choice-badge is-muted">শ্রেণী ও শাখা বেছে নিন</span>
              <?php endif; ?>
              <?php if ($classId > 0 && $filterNotice === '' && $groups !== []): ?>
                <span class="choice-badge<?= $completeness['pending'] === 0 ? ' is-ok' : ' is-warn' ?>">
                  নির্ধারণ <?= h(bnDigits((string) $completeness['percent'])) ?>%<?= $completeness['pending'] > 0 ? ' · বাকি ' . h(bnDigits((string) $completeness['pending'])) : '' ?>
                </span>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <div class="app-content">
          <div class="container-fluid">
            <?php include __DIR__ . '/../includes/flash.php'; ?>
            <?php if ($legacyMigratedChoices > 0): ?>
              <div class="alert alert-success">পুরনো জীববিজ্ঞান/উচ্চতর গণিত পছন্দ চতুর্থ বিষয়ে সরিয়ে নেওয়া হয়েছে (<?= h(bnDigits((string) $legacyMigratedChoices)) ?>টি)।</div>
            <?php endif; ?>
            <?php if (($rosterSync['paired'] ?? 0) > 0 || ($rosterSync['cleared'] ?? 0) > 0): ?>
              <div class="alert alert-success">
                <?php if (($rosterSync['paired'] ?? 0) > 0): ?>
                  কৃষি/গার্হস্থ্য পছন্দ-দল ডাটাবেসে সেভ হয়েছে (<?= h(bnDigits((string) $rosterSync['paired'])) ?>টি)।
                <?php endif; ?>
                <?php if (($rosterSync['cleared'] ?? 0) > 0): ?>
                  পুরনো জীববিজ্ঞান/উচ্চতর গণিত পছন্দ-দল মুছে সেভ হয়েছে (<?= h(bnDigits((string) $rosterSync['cleared'])) ?>টি)।
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($conflictCount > 0): ?>
              <div class="alert alert-warning">
                <?= h(bnDigits((string) $conflictCount)) ?> জন শিক্ষার্থীর কৃষি/গার্হস্থ্য ও মানবিক/অন্য চতুর্থ পছন্দ দুটোই আছে। <?= h(oneFourthSubjectRuleBn()) ?> সেভ করলে সেই আলাদা চতুর্থ পছন্দ সরবে; কৃষি/গার্হস্থ্যই থাকবে। (বিজ্ঞানে জীববিজ্ঞান/উচ্চতর গণিত পছন্দ কৃষির সাথে রাখা যায়—আবশ্যিক কোনটি তা বোঝাতে।)
              </div>
            <?php endif; ?>
            <?php if ($missingReligion > 0): ?>
              <div class="alert alert-warning">
                <?= h(bnDigits((string) $missingReligion)) ?> জন শিক্ষার্থীর ধর্ম খালি/অজানা—ধর্ম বিষয় মার্ক এন্ট্রিতে আসবে না। Student form থেকে ধর্ম বসান।
              </div>
            <?php endif; ?>
            <form method="get" class="card stat-card mb-3">
              <div class="card-body row g-2 align-items-end">
                <div class="col-md-3">
                  <label class="form-label">শিক্ষাবর্ষ</label>
                  <input class="form-control" name="session_year" value="<?= h($sessionYear) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">শ্রেণী</label>
                  <select class="form-select" name="cls" onchange="this.form.submit()">
                    <option value="">নির্বাচন করুন</option>
                    <?php foreach ($classes as $class): ?>
                      <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>><?= h((string) ($class['class_name_ban'] ?: $class['class_name'])) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label">শাখা / গ্রুপ</label>
                  <select class="form-select" name="sections">
                    <?= studentFilterSectionOptionsHtml($sections, $classId, $sectionId > 0 ? (string) $sectionId : '') ?>
                  </select>
                </div>
                <div class="col-md-2"><button class="btn btn-outline-primary w-100">দেখুন</button></div>
              </div>
            </form>

            <?php if ($sectionCompletenessReport !== []): ?>
              <section class="card stat-card mb-3">
                <div class="card-body">
                  <h4 class="h6 mb-2">শাখাভিত্তিক নির্ধারণ সম্পূর্ণতা (<?= h($sessionYear) ?>)</h4>
                  <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                      <thead>
                        <tr>
                          <th>শাখা</th>
                          <th>শিক্ষার্থী</th>
                          <th>পছন্দ দল</th>
                          <th>সম্পূর্ণ</th>
                          <th>বাকি</th>
                          <th></th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($sectionCompletenessReport as $row): ?>
                          <tr>
                            <td><?= h($row['label']) ?></td>
                            <td><?= h(bnDigits((string) $row['students'])) ?></td>
                            <td><?= $row['groups'] > 0 ? h(bnDigits((string) $row['groups'])) : '—' ?></td>
                            <td>
                              <?php if ($row['groups'] < 1): ?>
                                <span class="text-secondary">দল নেই</span>
                              <?php else: ?>
                                <?= h(bnDigits((string) $row['percent'])) ?>%
                              <?php endif; ?>
                            </td>
                            <td><?= $row['groups'] > 0 ? h(bnDigits((string) $row['pending'])) : '—' ?></td>
                            <td class="text-end">
                              <a class="btn btn-sm btn-outline-primary" href="subject-choices.php?<?= h(http_build_query([
                                  'cls' => $classId,
                                  'sections' => $row['section_id'],
                                  'session_year' => $sessionYear,
                              ])) ?>">খুলুন</a>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                </div>
              </section>
            <?php endif; ?>

            <?php if ($filterNotice !== ''): ?>
              <div class="alert alert-warning"><?= h($filterNotice) ?></div>
            <?php elseif ($classId < 1): ?>
              <div class="alert alert-info">শ্রেণী ও শাখা বেছে নিন। নবম/দশমে শাখার নাম বিজ্ঞান, মানবিক বা ব্যবসায় শিক্ষা রাখলে টেমপ্লেট চালু হবে।</div>
            <?php else: ?>
              <div class="alert choice-rules">
                <p class="small"><?= h($rulesGuide) ?></p>
              </div>
              <?php if (is_array($curriculum)): ?>
                <section class="card stat-card choice-curriculum">
                  <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start mb-2">
                      <div>
                        <h4 class="h5 mb-1"><?= h($curriculum['label_bn']) ?> গ্রুপের পাঠ্য তালিকা</h4>
                        <p class="text-secondary small mb-0">টেমপ্লেট শুধু অনুপস্থিত বিষয় যোগ করে; আগের বিষয় মুছে ফেলে না। ধর্ম বিষয় শিক্ষার্থীর ধর্ম অনুযায়ী মার্ক এন্ট্রিতে ফিল্টার হয়।</p>
                      </div>
                      <?php if ($canEdit && $canManageSubjects): ?>
                        <form method="post" class="choice-curriculum-actions">
                          <?= csrfField() ?>
                          <input type="hidden" name="action" value="apply_template">
                          <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                          <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                          <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                          <input type="hidden" name="study_group" value="<?= h($templateKey) ?>">
                          <button class="btn btn-success" type="submit"><?= $templateKey === 'junior' ? 'জুনিয়র টেমপ্লেট বসান' : 'গ্রুপ টেমপ্লেট বসান' ?></button>
                          <a class="btn btn-outline-secondary" href="subjects.php?class_id=<?= (int) $classId ?>&amp;section_id=<?= (int) $sectionId ?>">Subjects সম্পাদনা</a>
                        </form>
                      <?php endif; ?>
                    </div>
                    <div class="choice-curriculum-grid">
                      <div class="choice-curriculum-card">
                        <h5>আছে (<?= h(bnDigits((string) count($curriculum['present']))) ?>)</h5>
                        <?php if ($curriculum['present'] === []): ?>
                          <p class="text-secondary small mb-0">এখনো টেমপ্লেটের কোনো বিষয় নেই।</p>
                        <?php else: ?>
                          <ul><?php foreach ($curriculum['present'] as $row): ?><li><?= h((string) $row['name_bn']) ?></li><?php endforeach; ?></ul>
                        <?php endif; ?>
                      </div>
                      <div class="choice-curriculum-card">
                        <h5>বাকি (<?= h(bnDigits((string) count($curriculum['missing']))) ?>)</h5>
                        <?php if ($curriculum['missing'] === []): ?>
                          <p class="text-success small mb-0">টেমপ্লেট সম্পূর্ণ।</p>
                        <?php else: ?>
                          <ul><?php foreach ($curriculum['missing'] as $row): ?><li><?= h((string) $row['name_bn']) ?></li><?php endforeach; ?></ul>
                        <?php endif; ?>
                      </div>
                      <div class="choice-curriculum-card">
                        <h5>পছন্দের দল</h5>
                        <?php if ($curriculum['elective_ready'] === [] && $curriculum['elective_incomplete'] === []): ?>
                          <p class="text-secondary small mb-0">এই গ্রুপে অটো পছন্দ দল নেই।</p>
                        <?php else: ?>
                          <ul>
                            <?php foreach ($curriculum['elective_ready'] as $ready): ?>
                              <li class="text-success"><?= h($ready) ?> — প্রস্তুত</li>
                            <?php endforeach; ?>
                            <?php foreach ($curriculum['elective_incomplete'] as $pendingElective): ?>
                              <li class="text-warning-emphasis"><?= h($pendingElective) ?> — অসম্পূর্ণ</li>
                            <?php endforeach; ?>
                          </ul>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>
                </section>
              <?php elseif ($isSecondaryClass && $studyGroupKey === ''): ?>
                <div class="alert alert-warning">নবম/দশম শ্রেণীতে শাখার নামে <strong>বিজ্ঞান</strong>, <strong>মানবিক</strong> বা <strong>ব্যবসায় শিক্ষা/বাণিজ্য</strong> রাখলে গ্রুপ টেমপ্লেট চালু হবে।</div>
              <?php endif; ?>

            <?php if ($groups === []): ?>
              <div class="alert alert-info">
                এই শাখায় এখনো পছন্দের দল নেই (কৃষি/গার্হস্থ্য বা চতুর্থ বিষয়ের প্রার্থী)।
                <?php if ($templateKey !== '' && $canManageSubjects): ?>
                  উপরে <strong><?= $templateKey === 'junior' ? 'জুনিয়র টেমপ্লেট বসান' : 'গ্রুপ টেমপ্লেট বসান' ?></strong> চাপলে বিষয় তালিকা তৈরি হবে—বিজ্ঞানে উচ্চতর গণিত, মানবিকে অর্থনীতি/সামাজিক বিজ্ঞান, ব্যবসায়ে কৃষি/গার্হস্থ্য; <?= h(oneFourthSubjectRuleBn()) ?>
                <?php elseif (canManageModule('subjects', $teacher)): ?>
                  <a href="subjects.php?class_id=<?= (int) $classId ?>&amp;section_id=<?= (int) $sectionId ?>">Subjects</a> থেকে কৃষি/গার্হস্থ্য বা মানবিকের সামাজিক বিজ্ঞান যোগ করুন।
                <?php endif; ?>
              </div>
            <?php else: ?>
              <form method="post" class="card stat-card">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="save_choices">
                <input type="hidden" name="cls" value="<?= (int) $classId ?>">
                <input type="hidden" name="sections" value="<?= (int) $sectionId ?>">
                <input type="hidden" name="session_year" value="<?= h($sessionYear) ?>">
                <div class="card-body">
                  <div class="choice-complete-meter" data-completeness>
                    <strong>সম্পূর্ণতা <?= h(bnDigits((string) $completeness['percent'])) ?>%</strong>
                    <div class="choice-complete-bar" aria-hidden="true"><span style="width: <?= (int) $completeness['percent'] ?>%"></span></div>
                    <span class="text-secondary">শিক্ষার্থী <?= h(bnDigits((string) $completeness['complete'])) ?>/<?= h(bnDigits((string) $completeness['students'])) ?> · বাকি পছন্দ <?= h(bnDigits((string) $completeness['pending'])) ?></span>
                  </div>
                  <div class="choice-toolbar">
                    <input class="form-control choice-search" type="search" placeholder="রোল বা নাম" data-choice-search>
                    <?php if ($canEdit && ($isSecondaryClass || $isJuniorClass)): ?>
                      <label class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="require_complete" value="1" checked>
                        <span class="form-check-label">সব পছন্দ পূরণ বাধ্যতামূলক</span>
                      </label>
                    <?php endif; ?>
                  </div>
                  <?php if ($students === []): ?>
                    <p class="text-secondary mb-0">এই শাখায় ভর্তি শিক্ষার্থী নেই।</p>
                  <?php endif; ?>
                  <?php
                    $groupIndex = 0;
                    $scienceFourthIndex = null;
                    $scienceElectiveIndex = null;
                    $scienceElectiveGroup = '';
                    $scienceElectiveSubjects = [];
                    $scienceBioId = 0;
                    $scienceHmId = 0;
                    $scienceAdditionalIndex = null;
                    $scienceAdditionalSubjects = [];
                    $humanitiesFourthIndex = null;
                    $humanitiesElectiveIndex = null;
                    $humanitiesElectiveGroup = '';
                    $humanitiesElectiveSubjects = [];
                    $humanitiesAdditionalIndex = null;
                    $humanitiesAdditionalSubjects = [];
                    $humanitiesCivicsId = 0;
                    $humanitiesEconomicsId = 0;
                    $businessFourthIndex = null;
                    $businessElectiveIndex = null;
                    $businessElectiveGroup = '';
                    $businessElectiveSubjects = [];
                    $businessAdditionalIndex = null;
                    $businessAdditionalSubjects = [];
                    $sectionHasHumanitiesPair = $choiceStream === 'humanities';
                    $sectionHasBusinessBoard = $choiceStream === 'business';
                    if ($sectionHasScienceBioHmPair || $sectionHasHumanitiesPair || $sectionHasBusinessBoard) {
                        $scanIndex = 0;
                        foreach ($groups as $scanGroup => $scanSubjects) {
                            if ($scanGroup === fourthSubjectChoiceGroupName()) {
                                $scienceFourthIndex = $scanIndex;
                                $humanitiesFourthIndex = $scanIndex;
                                $businessFourthIndex = $scanIndex;
                            }
                            if ($scanGroup === secondaryAdditionalChoiceGroupName()) {
                                $scienceAdditionalIndex = $scanIndex;
                                $scienceAdditionalSubjects = $scanSubjects;
                                $humanitiesAdditionalIndex = $scanIndex;
                                $humanitiesAdditionalSubjects = $scanSubjects;
                                $businessAdditionalIndex = $scanIndex;
                                $businessAdditionalSubjects = $scanSubjects;
                            }
                            $scanFirst = $scanSubjects[0] ?? [];
                            if (
                                $scanGroup !== fourthSubjectChoiceGroupName()
                                && is_array($scanFirst)
                                && (subjectIsAgriculturePaper($scanFirst) || subjectIsHomeSciencePaper($scanFirst))
                            ) {
                                $scienceElectiveIndex = $scanIndex;
                                $scienceElectiveGroup = (string) $scanGroup;
                                $scienceElectiveSubjects = $scanSubjects;
                                $humanitiesElectiveIndex = $scanIndex;
                                $humanitiesElectiveGroup = (string) $scanGroup;
                                $humanitiesElectiveSubjects = $scanSubjects;
                                $businessElectiveIndex = $scanIndex;
                                $businessElectiveGroup = (string) $scanGroup;
                                $businessElectiveSubjects = $scanSubjects;
                            }
                            $scanIndex++;
                        }
                        foreach ($fourthCandidates as $scanSubject) {
                            if (subjectIsBiologyPaper($scanSubject)) {
                                $scienceBioId = (int) ($scanSubject['id'] ?? 0);
                            } elseif (subjectIsHigherMathPaper($scanSubject)) {
                                $scienceHmId = (int) ($scanSubject['id'] ?? 0);
                            } elseif (subjectIsCivicsPaper($scanSubject)) {
                                $humanitiesCivicsId = (int) ($scanSubject['id'] ?? 0);
                            } elseif (subjectIsEconomicsPaper($scanSubject)) {
                                $humanitiesEconomicsId = (int) ($scanSubject['id'] ?? 0);
                            }
                        }
                    }
                    $scienceExtraSubjects = array_merge($scienceElectiveSubjects, $scienceAdditionalSubjects);
                    $humanitiesExtraSubjects = array_merge($humanitiesElectiveSubjects, $humanitiesAdditionalSubjects);
                    $businessExtraSubjects = array_merge($businessElectiveSubjects, $businessAdditionalSubjects);
                    $sectionHasHumanitiesPair = $sectionHasHumanitiesPair
                        && $humanitiesFourthIndex !== null
                        && $humanitiesCivicsId > 0
                        && $humanitiesEconomicsId > 0;
                    $sectionHasBusinessBoard = $sectionHasBusinessBoard && $businessExtraSubjects !== [];
                  ?>
                  <?php if ($sectionHasScienceBioHmPair && $scienceFourthIndex !== null && $scienceBioId > 0 && $scienceHmId > 0): ?>
                    <section
                      class="choice-panel"
                      data-science-choice-board
                      data-bio-id="<?= $scienceBioId ?>"
                      data-hm-id="<?= $scienceHmId ?>"
                      data-fourth-group="<?= (int) $scienceFourthIndex ?>"
                      <?= $scienceElectiveIndex !== null ? ' data-elective-group="' . (int) $scienceElectiveIndex . '"' : '' ?>
                      <?= $scienceAdditionalIndex !== null ? ' data-additional-group="' . (int) $scienceAdditionalIndex . '"' : '' ?>
                    >
                      <h4>বিজ্ঞান: আবশ্যিক ও অতিরিক্ত</h4>
                      <p class="text-secondary small mb-2">
                        আগে আবশ্যিক বিষয় বাছুন: জীববিজ্ঞান অথবা উচ্চতর গণিত।
                        তারপর অতিরিক্ত বিষয় বাছুন। জীববিজ্ঞান আবশ্যিক হলে অতিরিক্ত হতে পারে উচ্চতর গণিত, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য, চারু ও কারুকলা বা সঙ্গীত।
                        উচ্চতর গণিত আবশ্যিক হলে অতিরিক্ত হতে পারে জীববিজ্ঞান, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য, চারু ও কারুকলা বা সঙ্গীত।
                        কিছু না বাছলে ডিফল্ট: জীববিজ্ঞান আবশ্যিক, উচ্চতর গণিত অতিরিক্ত। <?= h(oneFourthSubjectRuleBn()) ?>
                      </p>
                      <div class="choice-stats">
                        <span class="choice-stat" style="--pick:#1d6fbf">জীববিজ্ঞান আবশ্যিক <strong data-science-count="coreBio">0</strong></span>
                        <span class="choice-stat" style="--pick:#7a4ea3">উচ্চতর গণিত আবশ্যিক <strong data-science-count="coreHm">0</strong></span>
                        <span class="choice-stat" style="--pick:#7a4ea3">অতিরিক্ত উচ্চতর গণিত <strong data-science-count="extraHm">0</strong></span>
                        <span class="choice-stat" style="--pick:#1d6fbf">অতিরিক্ত জীববিজ্ঞান <strong data-science-count="extraBio">0</strong></span>
                        <?php if ($canEdit): ?>
                          <button type="button" class="choice-stat" data-science-fill="core-bio">সবাই জীববিজ্ঞান আবশ্যিক</button>
                          <button type="button" class="choice-stat" data-science-fill="core-hm">সবাই উচ্চতর গণিত আবশ্যিক</button>
                          <button type="button" class="choice-stat" data-science-fill="extra-hm">সবাই অতিরিক্ত উচ্চতর গণিত</button>
                          <button type="button" class="choice-stat" data-science-fill="extra-bio">সবাই অতিরিক্ত জীববিজ্ঞান</button>
                          <?php foreach ($scienceExtraSubjects as $electiveSubject): ?>
                            <?php $electiveId = (int) ($electiveSubject['id'] ?? 0); ?>
                            <button type="button" class="choice-stat" data-science-fill="extra-elective" data-extra-id="<?= $electiveId ?>">
                              সবাই অতিরিক্ত <?= h(trim((string) (($electiveSubject['subject_name_ban'] ?? '') ?: ($electiveSubject['subject_name'] ?? 'বিষয়')))) ?>
                            </button>
                          <?php endforeach; ?>
                        <?php endif; ?>
                      </div>
                      <?php foreach ($students as $student): ?>
                        <?php
                          $studentId = (int) $student['id'];
                          $fourthChosen = (int) ($choiceMap[$studentId][fourthSubjectChoiceGroupName()] ?? 0);
                          $electiveChosen = $scienceElectiveGroup !== '' ? (int) ($choiceMap[$studentId][$scienceElectiveGroup] ?? 0) : 0;
                          $additionalChosen = (int) ($choiceMap[$studentId][secondaryAdditionalChoiceGroupName()] ?? 0);
                          $coreIsHm = $fourthChosen === $scienceBioId;
                          $extraKey = $additionalChosen > 0 ? (string) $additionalChosen : ($electiveChosen > 0 ? (string) $electiveChosen : ($coreIsHm ? 'bio' : 'hm'));
                          $search = trim((string) $student['cls_roll'] . ' ' . ($student['name_ban'] ?? '') . ' ' . ($student['name_eng'] ?? ''));
                          $coreLabel = $coreIsHm ? 'উচ্চতর গণিত' : 'জীববিজ্ঞান';
                          $extraLabel = $coreIsHm ? 'জীববিজ্ঞান' : 'উচ্চতর গণিত';
                          foreach ($scienceExtraSubjects as $electiveSubject) {
                              $extraId = (int) ($electiveSubject['id'] ?? 0);
                              if ($extraId > 0 && ($extraId === $electiveChosen || $extraId === $additionalChosen)) {
                                  $extraLabel = trim((string) (($electiveSubject['subject_name_ban'] ?? '') ?: ($electiveSubject['subject_name'] ?? 'বিষয়')));
                              }
                          }
                        ?>
                        <div class="science-choice" data-choice-row data-science-choice data-search="<?= h($search) ?>">
                          <span class="choice-roll"><?= h((string) $student['cls_roll']) ?></span>
                          <span class="choice-name"><?= h((string) ($student['name_ban'] ?: $student['name_eng'])) ?></span>
                          <?php if ($canEdit): ?>
                            <div class="science-choice-steps">
                              <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $scienceFourthIndex ?>]" value="<?= $fourthChosen > 0 ? $fourthChosen : '' ?>" data-choice-group="<?= (int) $scienceFourthIndex ?>" data-choice-optional="1">
                              <?php if ($scienceElectiveIndex !== null): ?>
                                <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $scienceElectiveIndex ?>]" value="<?= $electiveChosen > 0 ? $electiveChosen : '' ?>" data-choice-group="<?= (int) $scienceElectiveIndex ?>" data-choice-optional="1">
                              <?php endif; ?>
                              <?php if ($scienceAdditionalIndex !== null): ?>
                                <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $scienceAdditionalIndex ?>]" value="<?= $additionalChosen > 0 ? $additionalChosen : '' ?>" data-choice-group="<?= (int) $scienceAdditionalIndex ?>" data-choice-optional="1">
                              <?php endif; ?>
                              <div class="science-choice-step">
                                <span class="science-choice-label">আবশ্যিক</span>
                                <button type="button" class="choice-pick<?= !$coreIsHm ? ' is-on' : '' ?>" style="--pick:#1d6fbf" data-science-core="bio" aria-pressed="<?= !$coreIsHm ? 'true' : 'false' ?>">জীববিজ্ঞান</button>
                                <button type="button" class="choice-pick<?= $coreIsHm ? ' is-on' : '' ?>" style="--pick:#7a4ea3" data-science-core="hm" aria-pressed="<?= $coreIsHm ? 'true' : 'false' ?>">উচ্চতর গণিত</button>
                              </div>
                              <div class="science-choice-step">
                                <span class="science-choice-label">অতিরিক্ত</span>
                                <button type="button" class="choice-pick<?= $extraKey === 'hm' ? ' is-on' : '' ?>" style="--pick:#7a4ea3" data-science-extra="hm" data-extra-for="bio" aria-pressed="<?= $extraKey === 'hm' ? 'true' : 'false' ?>"<?= $coreIsHm ? ' hidden' : '' ?>>উচ্চতর গণিত</button>
                                <button type="button" class="choice-pick<?= $extraKey === 'bio' ? ' is-on' : '' ?>" style="--pick:#1d6fbf" data-science-extra="bio" data-extra-for="hm" aria-pressed="<?= $extraKey === 'bio' ? 'true' : 'false' ?>"<?= $coreIsHm ? '' : ' hidden' ?>>জীববিজ্ঞান</button>
                                <?php foreach ($scienceExtraSubjects as $electiveSubject): ?>
                                  <?php
                                    $electiveId = (int) ($electiveSubject['id'] ?? 0);
                                    $electiveLabel = trim((string) (($electiveSubject['subject_name_ban'] ?? '') ?: ($electiveSubject['subject_name'] ?? 'বিষয়')));
                                    $electiveColor = subjectIsHomeSciencePaper($electiveSubject) ? '#c46a2a' : (subjectIsAgriculturePaper($electiveSubject) ? '#1f8a4c' : '#0f766e');
                                    $electiveOn = $electiveChosen === $electiveId || $additionalChosen === $electiveId;
                                    $electiveIsAgri = subjectIsAgriculturePaper($electiveSubject) || subjectIsHomeSciencePaper($electiveSubject);
                                  ?>
                                  <button type="button" class="choice-pick<?= $electiveOn ? ' is-on' : '' ?>" style="--pick: <?= h($electiveColor) ?>" data-science-extra="elective" data-extra-id="<?= $electiveId ?>"<?= $electiveIsAgri ? ' data-extra-agri="1"' : ' data-additional-extra="1"' ?> aria-pressed="<?= $electiveOn ? 'true' : 'false' ?>"><?= h($electiveLabel) ?></button>
                                <?php endforeach; ?>
                              </div>
                              <p class="science-choice-summary text-secondary" data-science-summary>আবশ্যিক: <?= h($coreLabel) ?> · অতিরিক্ত: <?= h($extraLabel) ?></p>
                            </div>
                          <?php else: ?>
                            <p class="science-choice-summary mb-0">আবশ্যিক: <?= h($coreLabel) ?> · অতিরিক্ত: <?= h($extraLabel) ?></p>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    </section>
                  <?php endif; ?>
                  <?php if ($sectionHasHumanitiesPair): ?>
                    <section
                      class="choice-panel"
                      data-humanities-choice-board
                      data-civics-id="<?= $humanitiesCivicsId ?>"
                      data-economics-id="<?= $humanitiesEconomicsId ?>"
                      data-fourth-group="<?= (int) $humanitiesFourthIndex ?>"
                      <?= $humanitiesElectiveIndex !== null ? ' data-elective-group="' . (int) $humanitiesElectiveIndex . '"' : '' ?>
                      <?= $humanitiesAdditionalIndex !== null ? ' data-additional-group="' . (int) $humanitiesAdditionalIndex . '"' : '' ?>
                    >
                      <h4>মানবিক: গ্রুপ ও অতিরিক্ত</h4>
                      <p class="text-secondary small mb-2">
                        আগে গ্রুপ বিষয় বাছুন: পৌরনীতি অথবা অর্থনীতি।
                        তারপর অতিরিক্ত বিষয় বাছুন। গ্রুপ বিষয় অতিরিক্ত হয় না।
                        পৌরনীতি গ্রুপ হলে অতিরিক্ত হতে পারে অর্থনীতি, চারু ও কারুকলা, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য বা সঙ্গীত।
                        অর্থনীতি গ্রুপ হলে অতিরিক্ত হতে পারে পৌরনীতি, চারু ও কারুকলা, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য বা সঙ্গীত।
                        কিছু না বাছলে ডিফল্ট: পৌরনীতি গ্রুপ, অর্থনীতি অতিরিক্ত। <?= h(oneFourthSubjectRuleBn()) ?>
                      </p>
                      <?php foreach ($students as $student): ?>
                        <?php
                          $studentId = (int) $student['id'];
                          $fourthChosen = (int) ($choiceMap[$studentId][fourthSubjectChoiceGroupName()] ?? 0);
                          $electiveChosen = $humanitiesElectiveGroup !== '' ? (int) ($choiceMap[$studentId][$humanitiesElectiveGroup] ?? 0) : 0;
                          $additionalChosen = (int) ($choiceMap[$studentId][secondaryAdditionalChoiceGroupName()] ?? 0);
                          $coreIsEconomics = $fourthChosen === $humanitiesCivicsId;
                          $extraKey = $additionalChosen > 0 ? (string) $additionalChosen : ($electiveChosen > 0 ? (string) $electiveChosen : ($coreIsEconomics ? 'civics' : 'economics'));
                          $search = trim((string) $student['cls_roll'] . ' ' . ($student['name_ban'] ?? '') . ' ' . ($student['name_eng'] ?? ''));
                          $coreLabel = $coreIsEconomics ? 'অর্থনীতি' : 'পৌরনীতি';
                          $extraLabel = $coreIsEconomics ? 'পৌরনীতি' : 'অর্থনীতি';
                          foreach ($humanitiesExtraSubjects as $extraSubject) {
                              $extraId = (int) ($extraSubject['id'] ?? 0);
                              if ($extraId > 0 && ($extraId === $electiveChosen || $extraId === $additionalChosen)) {
                                  $extraLabel = trim((string) (($extraSubject['subject_name_ban'] ?? '') ?: ($extraSubject['subject_name'] ?? 'বিষয়')));
                              }
                          }
                        ?>
                        <div class="science-choice" data-choice-row data-humanities-choice data-search="<?= h($search) ?>">
                          <span class="choice-roll"><?= h((string) $student['cls_roll']) ?></span>
                          <span class="choice-name"><?= h((string) ($student['name_ban'] ?: $student['name_eng'])) ?></span>
                          <?php if ($canEdit): ?>
                            <div class="science-choice-steps">
                              <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $humanitiesFourthIndex ?>]" value="<?= $fourthChosen > 0 ? $fourthChosen : '' ?>" data-choice-group="<?= (int) $humanitiesFourthIndex ?>" data-choice-optional="1">
                              <?php if ($humanitiesElectiveIndex !== null): ?>
                                <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $humanitiesElectiveIndex ?>]" value="<?= $electiveChosen > 0 ? $electiveChosen : '' ?>" data-choice-group="<?= (int) $humanitiesElectiveIndex ?>" data-choice-optional="1">
                              <?php endif; ?>
                              <?php if ($humanitiesAdditionalIndex !== null): ?>
                                <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $humanitiesAdditionalIndex ?>]" value="<?= $additionalChosen > 0 ? $additionalChosen : '' ?>" data-choice-group="<?= (int) $humanitiesAdditionalIndex ?>" data-choice-optional="1">
                              <?php endif; ?>
                              <div class="science-choice-step">
                                <span class="science-choice-label">গ্রুপ</span>
                                <button type="button" class="choice-pick<?= !$coreIsEconomics ? ' is-on' : '' ?>" data-humanities-core="civics" aria-pressed="<?= !$coreIsEconomics ? 'true' : 'false' ?>">পৌরনীতি</button>
                                <button type="button" class="choice-pick<?= $coreIsEconomics ? ' is-on' : '' ?>" data-humanities-core="economics" aria-pressed="<?= $coreIsEconomics ? 'true' : 'false' ?>">অর্থনীতি</button>
                              </div>
                              <div class="science-choice-step">
                                <span class="science-choice-label">অতিরিক্ত</span>
                                <button type="button" class="choice-pick<?= $extraKey === 'economics' ? ' is-on' : '' ?>" data-humanities-extra="economics" data-extra-for="civics"<?= $coreIsEconomics ? ' hidden' : '' ?>>অর্থনীতি</button>
                                <button type="button" class="choice-pick<?= $extraKey === 'civics' ? ' is-on' : '' ?>" data-humanities-extra="civics" data-extra-for="economics"<?= $coreIsEconomics ? '' : ' hidden' ?>>পৌরনীতি</button>
                                <?php foreach ($humanitiesExtraSubjects as $extraSubject): ?>
                                  <?php
                                    $extraId = (int) ($extraSubject['id'] ?? 0);
                                    $extraName = trim((string) (($extraSubject['subject_name_ban'] ?? '') ?: ($extraSubject['subject_name'] ?? 'বিষয়')));
                                    $extraOn = $electiveChosen === $extraId || $additionalChosen === $extraId;
                                  ?>
                                  <button type="button" class="choice-pick<?= $extraOn ? ' is-on' : '' ?>" data-humanities-extra="elective" data-extra-id="<?= $extraId ?>"<?= subjectIsAgriculturePaper($extraSubject) || subjectIsHomeSciencePaper($extraSubject) ? ' data-extra-agri="1"' : '' ?> aria-pressed="<?= $extraOn ? 'true' : 'false' ?>"><?= h($extraName) ?></button>
                                <?php endforeach; ?>
                              </div>
                              <p class="science-choice-summary text-secondary" data-humanities-summary>গ্রুপ: <?= h($coreLabel) ?> · অতিরিক্ত: <?= h($extraLabel) ?></p>
                            </div>
                          <?php else: ?>
                            <p class="science-choice-summary mb-0">গ্রুপ: <?= h($coreLabel) ?> · অতিরিক্ত: <?= h($extraLabel) ?></p>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    </section>
                  <?php endif; ?>
                  <?php if ($sectionHasBusinessBoard): ?>
                    <section
                      class="choice-panel"
                      data-business-choice-board
                      <?= $businessElectiveIndex !== null ? ' data-elective-group="' . (int) $businessElectiveIndex . '"' : '' ?>
                      <?= $businessAdditionalIndex !== null ? ' data-additional-group="' . (int) $businessAdditionalIndex . '"' : '' ?>
                      <?= $businessFourthIndex !== null ? ' data-fourth-group="' . (int) $businessFourthIndex . '"' : '' ?>
                    >
                      <h4>ব্যবসায় শিক্ষা: অতিরিক্ত বিষয়</h4>
                      <p class="text-secondary small mb-2">
                        একটি অতিরিক্ত বিষয় বাছুন: ভূগোল, বাংলাদেশ ও বিশ্বপরিচয়, কম্পিউটার শিক্ষা, কৃষি, গার্হস্থ্য, চারু ও কারুকলা, অথবা সঙ্গীত।
                        <?= h(oneFourthSubjectRuleBn()) ?>
                      </p>
                      <?php foreach ($students as $student): ?>
                        <?php
                          $studentId = (int) $student['id'];
                          $electiveChosen = $businessElectiveGroup !== '' ? (int) ($choiceMap[$studentId][$businessElectiveGroup] ?? 0) : 0;
                          $additionalChosen = (int) ($choiceMap[$studentId][secondaryAdditionalChoiceGroupName()] ?? 0);
                          $fourthChosen = (int) ($choiceMap[$studentId][fourthSubjectChoiceGroupName()] ?? 0);
                          $chosenExtra = $additionalChosen > 0 ? $additionalChosen : ($electiveChosen > 0 ? $electiveChosen : $fourthChosen);
                          $search = trim((string) $student['cls_roll'] . ' ' . ($student['name_ban'] ?? '') . ' ' . ($student['name_eng'] ?? ''));
                          $extraLabel = 'এখনো বাছেনি';
                          foreach ($businessExtraSubjects as $extraSubject) {
                              if ((int) ($extraSubject['id'] ?? 0) === $chosenExtra && $chosenExtra > 0) {
                                  $extraLabel = trim((string) (($extraSubject['subject_name_ban'] ?? '') ?: ($extraSubject['subject_name'] ?? 'বিষয়')));
                              }
                          }
                        ?>
                        <div class="science-choice" data-choice-row data-business-choice data-search="<?= h($search) ?>">
                          <span class="choice-roll"><?= h((string) $student['cls_roll']) ?></span>
                          <span class="choice-name"><?= h((string) ($student['name_ban'] ?: $student['name_eng'])) ?></span>
                          <?php if ($canEdit): ?>
                            <div class="science-choice-steps">
                              <?php if ($businessFourthIndex !== null): ?>
                                <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $businessFourthIndex ?>]" value="<?= $fourthChosen > 0 ? $fourthChosen : '' ?>" data-choice-group="<?= (int) $businessFourthIndex ?>" data-choice-optional="1">
                              <?php endif; ?>
                              <?php if ($businessElectiveIndex !== null): ?>
                                <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $businessElectiveIndex ?>]" value="<?= $electiveChosen > 0 ? $electiveChosen : '' ?>" data-choice-group="<?= (int) $businessElectiveIndex ?>" data-choice-optional="1">
                              <?php endif; ?>
                              <?php if ($businessAdditionalIndex !== null): ?>
                                <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $businessAdditionalIndex ?>]" value="<?= $additionalChosen > 0 ? $additionalChosen : '' ?>" data-choice-group="<?= (int) $businessAdditionalIndex ?>" data-choice-optional="1">
                              <?php endif; ?>
                              <div class="science-choice-step">
                                <span class="science-choice-label">অতিরিক্ত</span>
                                <?php foreach ($businessExtraSubjects as $extraSubject): ?>
                                  <?php
                                    $extraId = (int) ($extraSubject['id'] ?? 0);
                                    $extraName = trim((string) (($extraSubject['subject_name_ban'] ?? '') ?: ($extraSubject['subject_name'] ?? 'বিষয়')));
                                  ?>
                                  <button type="button" class="choice-pick<?= $chosenExtra === $extraId ? ' is-on' : '' ?>" data-business-extra="<?= $extraId ?>" data-extra-agri="<?= subjectIsAgriculturePaper($extraSubject) || subjectIsHomeSciencePaper($extraSubject) ? '1' : '0' ?>" aria-pressed="<?= $chosenExtra === $extraId ? 'true' : 'false' ?>"><?= h($extraName) ?></button>
                                <?php endforeach; ?>
                              </div>
                              <p class="science-choice-summary text-secondary" data-business-summary>অতিরিক্ত: <?= h($extraLabel) ?></p>
                            </div>
                          <?php else: ?>
                            <p class="science-choice-summary mb-0">অতিরিক্ত: <?= h($extraLabel) ?></p>
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    </section>
                  <?php endif; ?>
                  <?php foreach ($groups as $group => $groupSubjects): ?>
                    <?php
                      $labels = [];
                      $colors = [];
                      $isFourthGroup = $group === fourthSubjectChoiceGroupName();
                      $scienceBioHmPair = $isFourthGroup && isScienceBiologyHigherMathFourthPair($groupSubjects);
                      $sciencePairLabels = $scienceBioHmPair
                          ? scienceBiologyHigherMathFourthPickLabels($groupSubjects)
                          : [];
                      $isExclusiveElectiveGroup = !$isFourthGroup && $groupSubjects !== [] && (
                          subjectIsAgriculturePaper($groupSubjects[0] ?? [])
                          || subjectIsHomeSciencePaper($groupSubjects[0] ?? [])
                      );
                      $isAdditionalGroup = $group === secondaryAdditionalChoiceGroupName();
                      if (
                          ($sectionHasScienceBioHmPair && ($scienceBioHmPair || $isExclusiveElectiveGroup || $isAdditionalGroup || $isFourthGroup))
                          || ($sectionHasHumanitiesPair && ($isFourthGroup || $isExclusiveElectiveGroup || $isAdditionalGroup))
                          || ($sectionHasBusinessBoard && ($isFourthGroup || $isExclusiveElectiveGroup || $isAdditionalGroup))
                      ) {
                          $groupIndex++;
                          continue;
                      }
                      foreach ($groupSubjects as $pickIndex => $subject) {
                          $subjectId = (int) $subject['id'];
                          $labels[$subjectId] = $sciencePairLabels[$subjectId]
                              ?? (trim((string) ($subject['subject_name_ban'] ?: $subject['subject_name'])) ?: 'বিষয়');
                          if (subjectIsAgriculturePaper($subject)) {
                              $colors[$subjectId] = '#1f8a4c';
                          } elseif (subjectIsHomeSciencePaper($subject)) {
                              $colors[$subjectId] = '#c46a2a';
                          } elseif (subjectIsBiologyPaper($subject)) {
                              $colors[$subjectId] = '#1d6fbf';
                          } elseif (subjectIsHigherMathPaper($subject)) {
                              $colors[$subjectId] = '#7a4ea3';
                          } else {
                              $palette = ['#0f766e', '#b4536a', '#334155', '#b45309'];
                              $colors[$subjectId] = $palette[$pickIndex % count($palette)];
                          }
                      }
                      $counts = [];
                      $pending = 0;
                      $defaults = 0;
                      foreach ($students as $student) {
                          $chosen = (int) ($choiceMap[(int) $student['id']][$group] ?? 0);
                          if (!isset($labels[$chosen])) {
                              if ($isFourthGroup) {
                                  $defaults++;
                              } else {
                                  $pending++;
                              }
                              continue;
                          }
                          $counts[$chosen] = ($counts[$chosen] ?? 0) + 1;
                      }
                    ?>
                    <section
                      class="choice-panel"
                      data-choice-panel
                      data-group="<?= (int) $groupIndex ?>"
                      <?= $isFourthGroup ? ' data-choice-optional-panel="1"' : '' ?>
                      <?= $scienceBioHmPair ? ' data-science-bio-hm="1"' : '' ?>
                      <?= $isExclusiveElectiveGroup ? ' data-exclusive-elective="1"' : '' ?>
                    >
                      <h4><?= $isFourthGroup
                          ? ($scienceBioHmPair ? 'বিজ্ঞান: আবশ্যিক জীববিজ্ঞান না উচ্চতর গণিত?' : 'চতুর্থ বিষয় (GPA বোনাস)')
                          : h(implode(' বা ', $labels)) ?></h4>
                      <?php if ($isFourthGroup): ?>
                        <p class="text-secondary small mb-2">
                          <?php if ($scienceBioHmPair): ?>
                            জীববিজ্ঞান আবশ্যিক হলে অতিরিক্ত: উচ্চতর গণিত অথবা কৃষি/গার্হস্থ্য।
                            উচ্চতর গণিত আবশ্যিক হলে অতিরিক্ত: জীববিজ্ঞান অথবা কৃষি/গার্হস্থ্য।
                            কৃষি/গার্হস্থ্য নিলে উপরের অতিরিক্ত প্রার্থী মার্কশিট থেকে সরবে; কৃষি/গার্হস্থ্যই GPA বোনাস পাবে।
                            খালি রাখলে ডিফল্ট: জীববিজ্ঞান আবশ্যিক + উচ্চতর গণিত অতিরিক্ত। <?= h(oneFourthSubjectRuleBn()) ?>
                          <?php else: ?>
                            <?= h(oneFourthSubjectRuleBn()) ?> যেটি বেছে নেবেন শুধু সেটি GPA বোনাস পাবে; খালি রাখলে টেমপ্লেট ডিফল্ট। কৃষি/গার্হস্থ্য থাকলে এই প্যানেলের পছন্দ রাখা যায় না।
                          <?php endif; ?>
                        </p>
                      <?php elseif ($isExclusiveElectiveGroup && $sectionHasScienceBioHmPair): ?>
                        <p class="text-secondary small mb-2">
                          বিজ্ঞানে অতিরিক্ত হিসেবে কৃষি/গার্হস্থ্য নেওয়া যায়। জীববিজ্ঞান আবশ্যিক থাকলে উচ্চতর গণিত সরবে; উচ্চতর গণিত আবশ্যিক (বিজ্ঞান প্যানেলে «জীববিজ্ঞান অতিরিক্ত») থাকলে জীববিজ্ঞান সরবে।
                        </p>
                      <?php endif; ?>
                      <div class="choice-stats">
                        <?php foreach ($groupSubjects as $subject): ?>
                          <?php $subjectId = (int) $subject['id']; ?>
                          <?php if ($canEdit): ?>
                            <button type="button" class="choice-stat" style="--pick: <?= h($colors[$subjectId]) ?>" data-fill-group="<?= (int) $groupIndex ?>" data-fill-value="<?= $subjectId ?>">
                              সবাই <?= h($labels[$subjectId]) ?>
                              <strong data-count-for="<?= $subjectId ?>"><?= (int) ($counts[$subjectId] ?? 0) ?></strong>
                            </button>
                          <?php else: ?>
                            <span class="choice-stat" style="--pick: <?= h($colors[$subjectId]) ?>">
                              <?= h($labels[$subjectId]) ?>
                              <strong data-count-for="<?= $subjectId ?>"><?= (int) ($counts[$subjectId] ?? 0) ?></strong>
                            </span>
                          <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($isFourthGroup): ?>
                          <span class="choice-stat choice-pending"><?= $scienceBioHmPair ? 'ডিফল্ট (উচ্চতর গণিত অতিরিক্ত)' : 'ডিফল্ট' ?> <strong data-default-for="<?= (int) $groupIndex ?>"><?= (int) $defaults ?></strong></span>
                        <?php else: ?>
                          <span class="choice-stat choice-pending">বাকি <strong data-pending-for="<?= (int) $groupIndex ?>"><?= (int) $pending ?></strong></span>
                        <?php endif; ?>
                      </div>
                      <?php foreach ($students as $student): ?>
                        <?php
                          $studentId = (int) $student['id'];
                          $selected = (int) ($choiceMap[$studentId][$group] ?? 0);
                          if (!isset($labels[$selected])) {
                              $selected = 0;
                          }
                          $search = trim((string) $student['cls_roll'] . ' ' . ($student['name_ban'] ?? '') . ' ' . ($student['name_eng'] ?? ''));
                          $rowOpen = !$isFourthGroup && $selected === 0;
                        ?>
                        <div class="choice-row<?= $rowOpen ? ' is-open' : '' ?>" data-choice-row data-search="<?= h($search) ?>">
                          <span class="choice-roll"><?= h((string) $student['cls_roll']) ?></span>
                          <span class="choice-name"><?= h((string) ($student['name_ban'] ?: $student['name_eng'])) ?></span>
                          <span class="choice-picks">
                            <?php if ($canEdit): ?>
                              <input type="hidden" name="choice[<?= $studentId ?>][<?= (int) $groupIndex ?>]" value="<?= $selected > 0 ? $selected : '' ?>" data-choice-group="<?= (int) $groupIndex ?>"<?= $isFourthGroup ? ' data-choice-optional="1"' : '' ?>>
                              <?php foreach ($groupSubjects as $subject): ?>
                                <?php $subjectId = (int) $subject['id']; ?>
                                <button type="button" class="choice-pick<?= $selected === $subjectId ? ' is-on' : '' ?>" style="--pick: <?= h($colors[$subjectId]) ?>" data-pick="<?= $subjectId ?>" data-choice-group="<?= (int) $groupIndex ?>" aria-pressed="<?= $selected === $subjectId ? 'true' : 'false' ?>"><?= h($labels[$subjectId]) ?></button>
                              <?php endforeach; ?>
                            <?php else: ?>
                              <span class="choice-pick<?= $selected > 0 ? ' is-on' : '' ?>"<?= $selected > 0 ? ' style="--pick: ' . h($colors[$selected]) . '"' : '' ?>><?= h($selected > 0 ? $labels[$selected] : ($isFourthGroup ? ($scienceBioHmPair ? 'ডিফল্ট: উচ্চতর গণিত অতিরিক্ত' : 'টেমপ্লেট ডিফল্ট') : 'এখনো বাছেনি')) ?></span>
                            <?php endif; ?>
                          </span>
                        </div>
                      <?php endforeach; ?>
                    </section>
                    <?php $groupIndex++; ?>
                  <?php endforeach; ?>
                  <?php if ($canEdit && $students !== []): ?>
                    <div class="choice-savebar">
                      <span class="text-secondary"><?= $sectionHasScienceBioHmPair
                          ? 'বিজ্ঞান শাখায় অতিরিক্ত না বাছলে জীববিজ্ঞান আবশ্যিক এবং উচ্চতর গণিত অতিরিক্ত থাকে।'
                          : ($sectionHasHumanitiesPair
                              ? 'মানবিক শাখায় অতিরিক্ত না বাছলে পৌরনীতি গ্রুপ এবং অর্থনীতি অতিরিক্ত থাকে।'
                              : ($sectionHasBusinessBoard
                                  ? 'ব্যবসায় শিক্ষায় একটি অতিরিক্ত বিষয় বাছতে হবে।'
                                  : 'হলুদ সারি শুধু বাধ্যতামূলক পছন্দে বাকি (কৃষি/গার্হস্থ্য)।')) ?> <?= h(oneFourthSubjectRuleBn()) ?></span>
                      <button class="btn btn-primary">বিষয় নির্ধারণ সেভ</button>
                    </div>
                  <?php endif; ?>
                </div>
              </form>
            <?php endif; ?>
            <?php endif; ?>
          </div>
        </div>
<?php include __DIR__ . '/../includes/layout-end.php'; ?>
