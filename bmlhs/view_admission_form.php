<?php
$pageAssets = [];
$pageMeta = ['title' => 'শিক্ষার্থীর তথ্য বিবরণী', 'noindex' => true];
include('header.php');
include('navbar&marqueetag.php');

if (empty($_SESSION['admission_login_id']) || !ctype_digit((string) $_SESSION['admission_login_id'])) {
    header('Location: admission_login');
    exit;
}

$studentId = (int) $_SESSION['admission_login_id'];
try {
    ensureAdmissionSerialSchema(publicDatabase());
} catch (Throwable $schemaException) {
    error_log('view_admission_form schema: ' . $schemaException->getMessage());
}
$sql = "SELECT cls.class_name_ban as cls, s.cls_roll, sections.section_name_ban as sections_name, s.session_year, s.admission_serial, s.admission_token, s.admission_applied_at, s.name_ban, s.name_eng, s.gender, s.religion, s.fname_ban, s.fname_eng, s.father_nid_no, s.mname_ban, s.mname_eng, s.mother_nid_no, s.mobile, s.alt_mobile, s.birth_date, s.birth_reg_no, s.last_class, s.exam_roll, s.passing_year, s.scholarship_stipend_info, s.last_school_name, s.house_name, s.village, s.post_office, upazilas.bn_name as upazilla, districts.bn_name as district, s.student_pic FROM students_info s LEFT JOIN cls ON s.cls = cls.id LEFT JOIN sections ON s.sections = sections.id LEFT JOIN divisions ON s.division = divisions.id LEFT JOIN districts ON s.district = districts.id LEFT JOIN upazilas ON s.upazilla = upazilas.id WHERE s.id = ?";
$statement = $conn->prepare($sql);
$statement->bind_param('i', $studentId);
$statement->execute();
$query = $statement->get_result();
$row = ($query instanceof mysqli_result) ? $query->fetch_assoc() : null;
$statement->close();
if (!$row) {
    unset($_SESSION['admission_login_id']);
    header('Location: admission_login');
    exit;
}


include('admission_sheet.php');
include('footer.php');
