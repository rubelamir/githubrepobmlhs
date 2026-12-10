<?php
$pageAssets = [];
$pageMeta = ['title' => 'ভর্তি আবেদন প্রিভিউ', 'noindex' => true];
include('header.php');
include('navbar&marqueetag.php');

$studentId = (int) ($_GET['id'] ?? 0);
if ($studentId < 1) {
    header('Location: view_admission');
    exit;
}
$previewToken = (string) ($_GET['t'] ?? '');
$tokenValid = $previewToken !== '' && hash_equals(admissionPreviewToken($studentId), $previewToken);

// Ensure admission_applied_at exists before SELECT (schema marker can otherwise skip it).
try {
    ensureAdmissionSerialSchema(publicDatabase());
} catch (Throwable $schemaException) {
    error_log('view_public_preview schema: ' . $schemaException->getMessage());
}

$sqlBase = "SELECT cls.class_name_ban as cls, s.cls_roll, sections.section_name_ban as sections_name, s.session_year, s.admission_serial, s.admission_token, %s s.name_ban, s.name_eng, s.gender, s.religion, s.fname_ban, s.fname_eng, s.father_nid_no, s.mname_ban, s.mname_eng, s.mother_nid_no, s.mobile, s.alt_mobile, s.birth_date, s.birth_reg_no, s.last_class, s.exam_roll, s.passing_year, s.scholarship_stipend_info, s.last_school_name, s.house_name, s.village, s.post_office, upazilas.bn_name as upazilla, districts.bn_name as district, s.student_pic FROM students_info s LEFT JOIN cls ON s.cls = cls.id LEFT JOIN sections ON CAST(s.sections AS CHAR) = CAST(sections.id AS CHAR) LEFT JOIN districts ON s.district = districts.id LEFT JOIN upazilas ON s.upazilla = upazilas.id WHERE s.id = ? AND (s.sections = 'others' OR ((s.sections IS NULL OR s.sections = '') AND s.status = 0))";
$sql = sprintf($sqlBase, 's.admission_applied_at,');
$sqlFallback = sprintf($sqlBase, '');
$row = null;
$loadError = '';
try {
    if (!$tokenValid) {
        throw new RuntimeException('invalid preview token');
    }
    $statement = $conn->prepare($sql);
    if (!$statement) {
        $statement = $conn->prepare($sqlFallback);
    }
    if (!$statement) {
        throw new RuntimeException((string) $conn->error);
    }
    $statement->bind_param('i', $studentId);
    if (!$statement->execute()) {
        // Unknown column after a partial deploy — retry without admission_applied_at.
        $statement->close();
        $statement = $conn->prepare($sqlFallback);
        if (!$statement) {
            throw new RuntimeException((string) $conn->error);
        }
        $statement->bind_param('i', $studentId);
        if (!$statement->execute()) {
            throw new RuntimeException((string) $statement->error);
        }
    }
    $query = $statement->get_result();
    $row = ($query instanceof mysqli_result) ? $query->fetch_assoc() : null;
    $statement->close();
} catch (Throwable $exception) {
    if ($tokenValid) {
        error_log('view_public_preview: ' . $exception->getMessage());
    }
    $loadError = '';
}
if (!$row) {
    ?>
    <div class="container my-5">
        <div class="alert alert-warning">
            এই আবেদনের ফরম পাওয়া যায়নি।
            <?php if ($loadError !== ''): ?><small class="d-block text-muted"><?= h($loadError) ?></small><?php endif; ?>
        </div>
        <a class="btn btn-outline-primary" href="view_admission">আবেদনকারীর তালিকায় ফিরে যান</a>
    </div>
    <?php
    include('footer.php');
    exit;
}

// Public view: the birth registration number stays hidden.
$admPublicPreview = true;
include('admission_sheet.php');
include('footer.php');
