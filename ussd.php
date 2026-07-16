<?php
include "config.php";
include "sms.php";

$phone = $_POST['phoneNumber'] ?? '';
$text  = $_POST['text']        ?? '';

// Safety check — only run via POST from Africa's Talking
if (empty($phone)) {
    echo "USSD system is running.";
    exit;
}

$inputs = ($text === '') ? [] : explode('*', $text);
$step   = count($inputs);

function ussd_con($msg) { echo "CON " . trim($msg); exit; }
function ussd_end($msg) { echo "END " . trim($msg); exit; }
function inp($n) { global $inputs; return isset($inputs[$n]) ? trim($inputs[$n]) : ''; }

function servicesMenu($rw, $hospitalName) {
    return $rw
        ? "Murakaza neza $hospitalName\nHitamo serivisi:\n1. Gufata gahunda\n2. Kureba gahunda\n3. Amakuru y'ivuriro"
        : "Welcome to $hospitalName\nSelect a service:\n1. Book Appointment\n2. Check Appointment\n3. Hospital Info";
}

// ============================================================
// STEP 0 — Language
// ============================================================
if ($step === 0) {
    ussd_con("Welcome /\nUrakaza neza \n1. English\n2. Kinyarwanda");
}

$lang = inp(0);
$rw   = ($lang === '2');

if ($lang !== '1' && $lang !== '2') {
    ussd_end("Invalid choice. Please dial again.\nIhitamo ntiriho. Ongera uhamagare.");
}

// ============================================================
// STEP 1 — Hospital selection
// ============================================================
if ($step === 1) {
    $res = $conn->query("SELECT id, hospital_name FROM hospitals WHERE status='active' ORDER BY hospital_name");
    if (!$res || $res->num_rows === 0) {
        ussd_end($rw ? "Nta bitaro bihari. Ongera ugerageze." : "No hospitals available. Please try again.");
    }
    $menu = $rw ? "Hitamo ivuriro:\n" : "Select a hospital:\n";
    $i = 1;
    while ($h = $res->fetch_assoc()) {
        $menu .= "$i. {$h['hospital_name']}\n";
        $i++;
    }
    ussd_con($menu);
}

// Map hospital by position
$hospitalChoice = (int)inp(1);
$res = $conn->query("SELECT id, hospital_name FROM hospitals WHERE status='active' ORDER BY hospital_name");
$hospitals = $res->fetch_all(MYSQLI_ASSOC);
$hIndex = $hospitalChoice - 1;
if (!isset($hospitals[$hIndex])) {
    ussd_end($rw ? "Ihitamo ntiriho. Ongera uhamagare." : "Invalid choice. Please dial again.");
}
$hospitalId   = $hospitals[$hIndex]['id'];
$hospitalName = $hospitals[$hIndex]['hospital_name'];

// ============================================================
// STEP 2 — Check if patient is registered
// ============================================================
if ($step === 2) {
    $stmt = $conn->prepare("SELECT id FROM patients WHERE phone = ? AND hospital_id = ?");
    $stmt->bind_param("si", $phone, $hospitalId);
    $stmt->execute();
    $exists = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$exists) {
        ussd_con($rw ? "Mwandikishije bwa mbere.\nShyiraho amazina yanyu yuzuye:" : "First time here.\nEnter your full name:");
    }

    ussd_con(servicesMenu($rw, $hospitalName));
}

// Check registration status
$stmt = $conn->prepare("SELECT id FROM patients WHERE phone = ? AND hospital_id = ?");
$stmt->bind_param("si", $phone, $hospitalId);
$stmt->execute();
$patientRow   = $stmt->get_result()->fetch_assoc();
$stmt->close();
$isRegistered = ($patientRow !== null);
$patientId    = $isRegistered ? $patientRow['id'] : null;

// ── REGISTRATION FLOW (unregistered patients only)
if (!$isRegistered) {

    if ($step === 3) {
        $name = inp(2);
        if (strlen($name) < 2) {
            ussd_end($rw ? "Izina ntiriho. Ongera uhamagare." : "Invalid name. Please dial again.");
        }
        ussd_con($rw ? "Injiza indangamuntu:" : "Enter your National ID:");
    }

    if ($step === 4) {
        $nationalId = inp(3);
        if (strlen($nationalId) < 4) {
            ussd_end($rw ? "Indangamuntu ntiriho. Ongera uhamagare." : "Invalid National ID. Please dial again.");
        }
        ussd_con($rw ? "Injiza akarere uturukamo:" : "Enter your district:");
    }

    if ($step === 5) {
        $fullName   = inp(2);
        $nationalId = inp(3);
        $district   = inp(4);

        if (strlen($district) < 2) {
            ussd_end($rw ? "Akarere ntiriho. Ongera uhamagare." : "Invalid district. Please dial again.");
        }

        $stmt = $conn->prepare("SELECT id FROM patients WHERE national_id = ? AND hospital_id = ?");
        $stmt->bind_param("si", $nationalId, $hospitalId);
        $stmt->execute();
        $dupId = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($dupId) {
            ussd_end($rw ? "Indangamuntu isanzwe ikoreshwa muri iki bitaro." : "This National ID is already registered at this hospital.");
        }

        $langUsed = $rw ? 'rw' : 'en';
        $stmt = $conn->prepare("INSERT INTO patients (hospital_id, phone, full_name, national_id, district, language_used) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssss", $hospitalId, $phone, $fullName, $nationalId, $district, $langUsed);
        $stmt->execute();
        $patientId = $stmt->insert_id;
        $stmt->close();

        ussd_con(servicesMenu($rw, $hospitalName));
    }

    // For unregistered patients, stop here
    ussd_end($rw ? "Hari ikibazo. Ongera uhamagare." : "Something went wrong. Please dial again.");
}

// ============================================================
// SERVICES FLOW (registered patients only)
// registered:     lang(0) hospital(1) service(2)
// new registered: lang(0) hospital(1) name(2) id(3) district(4) service(5)
// ============================================================
$service = $isRegistered ? inp(2) : inp(5);

// ── SERVICE 1: BOOK APPOINTMENT
if ($service === '1') {

    if ($step === 3) {
        $stmt = $conn->prepare("SELECT id, department_name FROM departments WHERE hospital_id = ? ORDER BY department_name");
        $stmt->bind_param("i", $hospitalId);
        $stmt->execute();
        $depts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($depts)) {
            ussd_end($rw ? "Nta service zihari ubu." : "No departments available at this time.");
        }

        $menu = $rw ? "Hitamo serivisi:\n" : "Select department:\n";
        $i = 1;
        foreach ($depts as $d) {
            $menu .= "$i. {$d['department_name']}\n";
            $i++;
        }
        ussd_con($menu);
    }

    // Map department
    $deptChoice = (int)inp(3);
    $stmt = $conn->prepare("SELECT id, department_name FROM departments WHERE hospital_id = ? ORDER BY department_name");
    $stmt->bind_param("i", $hospitalId);
    $stmt->execute();
    $deptRows  = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $deptIndex = $deptChoice - 1;
    if (!isset($deptRows[$deptIndex])) {
        ussd_end($rw ? "Ihitamo ntiriho. Ongera uhamagare." : "Invalid choice. Please dial again.");
    }
    $deptId   = $deptRows[$deptIndex]['id'];
    $deptName = $deptRows[$deptIndex]['department_name'];

    if ($step === 4) {
        $stmt = $conn->prepare("SELECT id, appointment_date, appointment_time FROM slots WHERE hospital_id = ? AND department_id = ? AND booked_patients < max_patients ORDER BY appointment_date, appointment_time");
        $stmt->bind_param("ii", $hospitalId, $deptId);
        $stmt->execute();
        $slots = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($slots)) {
            ussd_end($rw ? "Nta gahunda zihari muri $deptName ubu." : "No available slots in $deptName at this time.");
        }

        $menu = $rw ? "Hitamo igihe:\n" : "Select a slot:\n";
        $i = 1;
        foreach ($slots as $s) {
            $date = date('d M Y', strtotime($s['appointment_date']));
            $time = date('h:i A', strtotime($s['appointment_time']));
            $menu .= "$i. $date $time\n";
            $i++;
        }
        ussd_con($menu);
    }

    if ($step === 5) {
        $slotChoice = (int)inp(4);

        $stmt = $conn->prepare("SELECT id, appointment_date, appointment_time FROM slots WHERE hospital_id = ? AND department_id = ? AND booked_patients < max_patients ORDER BY appointment_date, appointment_time");
        $stmt->bind_param("ii", $hospitalId, $deptId);
        $stmt->execute();
        $slotRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $slotIndex = $slotChoice - 1;
        if (!isset($slotRows[$slotIndex])) {
            ussd_end($rw ? "Ihitamo ntiriho. Ongera uhamagare." : "Invalid slot. Please dial again.");
        }

        $slotId   = $slotRows[$slotIndex]['id'];
        $slotDate = date('d M Y', strtotime($slotRows[$slotIndex]['appointment_date']));
        $slotTime = date('h:i A', strtotime($slotRows[$slotIndex]['appointment_time']));

        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare("SELECT id FROM slots WHERE id = ? AND booked_patients < max_patients FOR UPDATE");
            $stmt->bind_param("i", $slotId);
            $stmt->execute();
            $locked = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$locked) {
                $conn->rollback();
                ussd_end($rw ? "Igihe cyafashwe n'undi. Hitamo ikindi." : "Slot just got fully booked. Please choose another.");
            }

            $code = 'APT' . strtoupper(substr(md5(uniqid()), 0, 6));

            $stmt = $conn->prepare("INSERT INTO appointments (appointment_code, patient_id, hospital_id, department_id, slot_id, status) VALUES (?, ?, ?, ?, ?, 'pending')");
            $stmt->bind_param("siiii", $code, $patientId, $hospitalId, $deptId, $slotId);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare("UPDATE slots SET booked_patients = booked_patients + 1 WHERE id = ?");
            $stmt->bind_param("i", $slotId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $smsMsg = $rw
                ? "MediCare - Gahunda Yemejwe\nIvuriro: $hospitalName\nSerivisi: $deptName\nTariki: $slotDate\nIsaha: $slotTime\nCode: $code\nBika code yawe neza."
                : "MediCare Appointment Confirmed\nHospital: $hospitalName\nDept: $deptName\nDate: $slotDate\nTime: $slotTime\nCode: $code\nKeep this code to check your appointment.";
            sendSMS($phone, $smsMsg);

            ussd_end($rw
                ? "Gahunda yafashwe!\nTariki: $slotDate\nIsaha: $slotTime\nCode: $code\nBika code yawe."
                : "Appointment booked!\nDate: $slotDate\nTime: $slotTime\nCode: $code\nKeep your code safe.");

        } catch (Exception $e) {
            $conn->rollback();
            ussd_end($rw ? "Hari ikibazo. Ongera uhamagare." : "Something went wrong. Please dial again.");
        }
    }

} // end SERVICE 1

// ── SERVICE 2: CHECK APPOINTMENT
if ($service === '2') {

    $stmt = $conn->prepare("
        SELECT a.id, a.status, a.appointment_code,
               s.appointment_date, s.appointment_time,
               d.department_name
        FROM appointments a
        JOIN patients    p ON a.patient_id    = p.id
        JOIN slots       s ON a.slot_id       = s.id
        JOIN departments d ON a.department_id = d.id
        WHERE p.phone = ? AND a.hospital_id = ?
        ORDER BY s.appointment_date DESC, s.appointment_time DESC
    ");
    $stmt->bind_param("si", $phone, $hospitalId);
    $stmt->execute();
    $appts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (empty($appts)) {
        ussd_end($rw
            ? "Nta gahunda mufite muri ibi bitaro."
            : "You have no appointments at this hospital.");
    }

    if (count($appts) === 1) {
        $a      = $appts[0];
        $date   = date('d M Y', strtotime($a['appointment_date']));
        $time   = date('h:i A', strtotime($a['appointment_time']));
        $status = ucfirst($a['status']);
        ussd_end($rw
            ? "Gahunda yawe:\nSerivisi: {$a['department_name']}\nTariki: $date\nIsaha: $time\nCode: {$a['appointment_code']}\nInkuru: $status"
            : "Your appointment:\nDept: {$a['department_name']}\nDate: $date\nTime: $time\nCode: {$a['appointment_code']}\nStatus: $status");
    }

    if ($step === 3) {
        $menu = $rw ? "Hitamo gahunda:\n" : "Select appointment:\n";
        $i = 1;
        foreach ($appts as $a) {
            $date = date('d M Y', strtotime($a['appointment_date']));
            $menu .= "$i. {$a['department_name']} - $date\n";
            $i++;
        }
        ussd_con($menu);
    }

    if ($step === 4) {
        $choice = (int)inp(3);
        $index  = $choice - 1;
        if (!isset($appts[$index])) {
            ussd_end($rw ? "Ihitamo ntiriho. Ongera uhamagare." : "Invalid choice. Please dial again.");
        }
        $a      = $appts[$index];
        $date   = date('d M Y', strtotime($a['appointment_date']));
        $time   = date('h:i A', strtotime($a['appointment_time']));
        $status = ucfirst($a['status']);
        ussd_end($rw
            ? "Gahunda yawe:\nSerivisi: {$a['department_name']}\nTariki: $date\nIsaha: $time\nCode: {$a['appointment_code']}\nInkuru: $status"
            : "Your appointment:\nDept: {$a['department_name']}\nDate: $date\nTime: $time\nCode: {$a['appointment_code']}\nStatus: $status");
    }

} // end SERVICE 2

// ── SERVICE 3: HOSPITAL INFO
if ($service === '3') {
    $stmt = $conn->prepare("SELECT hospital_name, location, phone, hospital_info_en, hospital_info_rw FROM hospitals WHERE id = ?");
    $stmt->bind_param("i", $hospitalId);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $details = $rw
        ? ($info['hospital_info_rw'] ?? $info['hospital_info_en'] ?? '')
        : ($info['hospital_info_en'] ?? '');

    ussd_end($rw
        ? "Amakuru y'ivuriro:\n{$info['hospital_name']}\nAmerekezo: {$info['location']}\nTel: {$info['phone']}\n$details"
        : "Hospital Info:\n{$info['hospital_name']}\nLocation: {$info['location']}\nTel: {$info['phone']}\n$details");

} // end SERVICE 3

// Fallback
ussd_end($rw ? "Hari ikibazo. Ongera uhamagare." : "Something went wrong. Please dial again.");