<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'household_encoder') {
    header('Location: ../login.php');
    exit;
}

// Display error message if set
if (isset($_SESSION['error_message'])) {
    $error = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// Display success message if set
if (isset($_SESSION['success_message'])) {
    $success = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

$barangay_id = $_SESSION['barangay_id'];
if (!$barangay_id) {
    header('Location: ../login.php');
    exit;
}

require_once '../includes/config.php';
$conn = getDBConnection();

// Get barangay and municipality info
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$barangay_info = $stmt->get_result()->fetch_assoc();
$barangay_name = $barangay_info['barangay_name'] ?? 'Unknown';
$municipality_name = $barangay_info['municipality_name'] ?? 'Unknown';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Household Information
    $household_number = trim($_POST['household_number']);

    // Validate household number is not empty
    if (empty($household_number)) {
        $_SESSION['error_message'] = "Household Number is required.";
        header("Location: add_resident.php");
        exit;
    }

    // Check for duplicate household number in the same barangay
    $dup_stmt = $conn->prepare("SELECT id FROM households WHERE household_number = ? AND barangay_id = ? LIMIT 1");
    $dup_stmt->bind_param("si", $household_number, $barangay_id);
    $dup_stmt->execute();
    $duplicate_result = $dup_stmt->get_result();

    if ($duplicate_result->num_rows > 0) {
        $_SESSION['error_message'] = "This Household Number already exists in this barangay.";
        header("Location: add_resident.php");
        exit;
    }
    $date_registered = $_POST['date_registered'];
    $sitio_purok = $_POST['sitio_purok'];
    $barangay_name = $_POST['barangay_name'];
    $pwd_household_member = $_POST['pwd_household_member'];
    $pwd_id_card_number = $_POST['pwd_id_card_number'] ?? null;

    // Name of Respondent
    $respondent_lastname = $_POST['respondent_lastname'];
    $respondent_firstname = $_POST['respondent_firstname'];
    $respondent_middlename = $_POST['respondent_middlename'] ?? null;
    $respondent_relationship_to_head = $_POST['respondent_relationship_to_head'];

    // Ethnicity
    $ethnicity = $_POST['ethnicity'];
    $ip_tribe = $_POST['ip_tribe'] ?? null;
    $ip_household_member_name = $_POST['ip_household_member_name'] ?? null;

    // Socioeconomic Status
    $socioeconomic_status = $_POST['socioeconomic_status'];
    $nhts_household_number = $_POST['nhts_household_number'] ?? null;

    // Environmental Health Data
    $drainage = $_POST['drainage'];
    $shelter = $_POST['shelter'];
    $source_of_water_supply = $_POST['source_of_water_supply'];
    $source_of_water_supply_other = $_POST['source_of_water_supply_other'] ?? null;
    $toilet_facility = $_POST['toilet_facility'];
    $type_of_shelter = $_POST['type_of_shelter'];
    $type_of_shelter_other = $_POST['type_of_shelter_other'] ?? null;
    $solid_waste_management = $_POST['solid_waste_management'];
    
    // Add these missing variables
    $water_source = $_POST['water_source'] ?? '';
    $sanitation_type = $_POST['sanitation_type'] ?? '';
    $type_of_water_supply = $_POST['type_of_water_supply'] ?? '';
    $type_of_toilet_facility = $_POST['type_of_toilet_facility'] ?? '';

    // Socio-Economic Information
    $monthly_income = $_POST['monthly_income'] ? (float)$_POST['monthly_income'] : 0.00;
    $monthly_expenses = $_POST['monthly_expenses'] ? (float)$_POST['monthly_expenses'] : 0.00;
    $primary_income_source = $_POST['primary_income_source'] ?? null;
    $secondary_income_source = $_POST['secondary_income_source'] ?? null;
    $government_beneficiaries = isset($_POST['government_beneficiaries']) ? implode(', ', $_POST['government_beneficiaries']) : null;

    // Verification Details
    $verified_by = $_POST['verified_by'];
    $position = $_POST['position'];
    $date_verified = $_POST['date_verified'];

    // Set missing fields to null
    $respondent_contact_number = null;
    $signature_head = null;
    $signature_officer = null;

    // Start transaction
    $conn->begin_transaction();

    try {
        // Insert household - UPDATED with all 40 columns
        // Insert household - WITHOUT created_at (let MySQL use default)
$household_id = uniqid('HH-');
$stmt = $conn->prepare("INSERT INTO households (id, household_number, date_registered, barangay_id, sitio_purok, pwd_household_member, pwd_id_card_number, respondent_lastname, respondent_firstname, respondent_middlename, respondent_relationship_to_head, respondent_contact_number, ethnicity, ip_tribe, ip_household_member_name, socioeconomic_status, nhts_household_number, water_source, sanitation_type, solid_waste_management, monthly_income, monthly_expenses, primary_income_source, secondary_income_source, government_beneficiaries, verified_by, position, date_verified, signature_head, signature_officer, drainage, shelter, source_of_water_supply, toilet_facility, type_of_shelter, source_of_water_supply_other, type_of_shelter_other, type_of_water_supply, type_of_toilet_facility) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

$stmt->bind_param(
    "sssisssssssssssssssssddssssssssssssssss",  // 39 characters: 37 strings + 1 integer + 2 doubles
    $household_id,
    $household_number,
    $date_registered,
    $barangay_id,
    $sitio_purok,
    $pwd_household_member,
    $pwd_id_card_number,
    $respondent_lastname,
    $respondent_firstname,
    $respondent_middlename,
    $respondent_relationship_to_head,
    $respondent_contact_number,
    $ethnicity,
    $ip_tribe,
    $ip_household_member_name,
    $socioeconomic_status,
    $nhts_household_number,
    $water_source,
    $sanitation_type,
    $solid_waste_management,
    $monthly_income,
    $monthly_expenses,
    $primary_income_source,
    $secondary_income_source,
    $government_beneficiaries,
    $verified_by,
    $position,
    $date_verified,
    $signature_head,
    $signature_officer,
    $drainage,
    $shelter,
    $source_of_water_supply,
    $toilet_facility,
    $type_of_shelter,
    $source_of_water_supply_other,
    $type_of_shelter_other,
    $type_of_water_supply,
    $type_of_toilet_facility
);

        $stmt->execute();

        // Insert household communication
        if (isset($_POST['communication_type']) && is_array($_POST['communication_type'])) {
            foreach ($_POST['communication_type'] as $index => $type) {
                if (!empty($type)) {
                    $qty = isset($_POST['communication_qty'][$index]) ? (int)$_POST['communication_qty'][$index] : 0;
                    $other = isset($_POST['communication_other'][$index]) ? $_POST['communication_other'][$index] : null;
                    $final_type = ($type === 'Others' && !empty($other)) ? $other : $type;

                    $stmt = $conn->prepare("INSERT INTO household_means_communication (household_id, communication_type, quantity) VALUES (?, ?, ?)");
                    $stmt->bind_param("ssi", $household_id, $final_type, $qty);
                    $stmt->execute();
                }
            }
        }

        // Insert household transportation
        if (isset($_POST['transportation_type']) && is_array($_POST['transportation_type'])) {
            foreach ($_POST['transportation_type'] as $index => $type) {
                if (!empty($type)) {
                    $qty = isset($_POST['transportation_qty'][$index]) ? (int)$_POST['transportation_qty'][$index] : 0;
                    $other = isset($_POST['transportation_other'][$index]) ? $_POST['transportation_other'][$index] : null;
                    $final_type = ($type === 'Others' && !empty($other)) ? $other : $type;

                    $stmt = $conn->prepare("INSERT INTO household_transportation (household_id, transportation_type, quantity) VALUES (?, ?, ?)");
                    $stmt->bind_param("ssi", $household_id, $final_type, $qty);
                    $stmt->execute();
                }
            }
        }

        // Insert household cooking methods
        if (isset($_POST['cooking_type']) && is_array($_POST['cooking_type'])) {
            foreach ($_POST['cooking_type'] as $index => $type) {
                if (!empty($type)) {
                    $qty = isset($_POST['cooking_qty'][$index]) ? (int)$_POST['cooking_qty'][$index] : 0;
                    $other = isset($_POST['cooking_other'][$index]) ? $_POST['cooking_other'][$index] : null;
                    $final_type = ($type === 'Others' && !empty($other)) ? $other : $type;

                    $stmt = $conn->prepare("INSERT INTO household_cooking_methods (household_id, cooking_type, quantity) VALUES (?, ?, ?)");
                    $stmt->bind_param("ssi", $household_id, $final_type, $qty);
                    $stmt->execute();
                }
            }
        }

        // Insert household appliances
        if (isset($_POST['appliance_type']) && is_array($_POST['appliance_type'])) {
            foreach ($_POST['appliance_type'] as $index => $type) {
                if (!empty($type)) {
                    $qty = isset($_POST['appliance_qty'][$index]) ? (int)$_POST['appliance_qty'][$index] : 0;
                    $other = isset($_POST['appliance_other'][$index]) ? $_POST['appliance_other'][$index] : null;
                    $final_type = ($type === 'Others' && !empty($other)) ? $other : $type;

                    $stmt = $conn->prepare("INSERT INTO household_appliances (household_id, appliance_type, quantity) VALUES (?, ?, ?)");
                    $stmt->bind_param("ssi", $household_id, $final_type, $qty);
                    $stmt->execute();
                }
            }
        }

        // Insert household income sources
        if (isset($_POST['income_type']) && is_array($_POST['income_type'])) {
            foreach ($_POST['income_type'] as $index => $type) {
                if (!empty($type)) {
                    $qty = isset($_POST['income_qty'][$index]) ? (int)$_POST['income_qty'][$index] : 0;
                    $other = isset($_POST['income_other'][$index]) ? $_POST['income_other'][$index] : null;
                    $final_type = ($type === 'Others' && !empty($other)) ? $other : $type;

                    $stmt = $conn->prepare("INSERT INTO household_income_sources (household_id, income_type, quantity) VALUES (?, ?, ?)");
                    $stmt->bind_param("ssi", $household_id, $final_type, $qty);
                    $stmt->execute();
                }
            }
        }

        // Insert household members
        echo "Checking for household members...<br>";

        // Initialize members_added flag
        $members_added = false;

        // Check if member_lastname exists and is a non-empty array
        if (isset($_POST['member_lastname']) && is_array($_POST['member_lastname']) && !empty($_POST['member_lastname'])) {
            echo "Member array found with " . count($_POST['member_lastname']) . " entries.<br>";

            // Loop through each member
            foreach ($_POST['member_lastname'] as $index => $lastname) {
                // Skip if lastname is empty
                if (empty(trim($lastname))) {
                    continue;
                }

                // Check if firstname exists and is not empty for this index
                if (isset($_POST['member_firstname'][$index]) && !empty(trim($_POST['member_firstname'][$index]))) {
                    $members_added = true;

                    // Get all member data with safe defaults
                    $member_lastname = trim($lastname);
                    $member_firstname = trim($_POST['member_firstname'][$index]);
                    $member_middlename = isset($_POST['member_middlename'][$index]) ? trim($_POST['member_middlename'][$index]) : '';
                    $member_birthdate = isset($_POST['member_birthdate'][$index]) ? $_POST['member_birthdate'][$index] : '';
                    $member_sex = isset($_POST['member_sex'][$index]) ? $_POST['member_sex'][$index] : '';
                    $member_civil_status = isset($_POST['member_civil_status'][$index]) ? $_POST['member_civil_status'][$index] : '';
                    $member_relationship = isset($_POST['member_relationship'][$index]) ? $_POST['member_relationship'][$index] : '';
                    $member_occupation = isset($_POST['member_occupation'][$index]) ? $_POST['member_occupation'][$index] : '';

                    // Additional fields for members
                    $member_philhealth_id = isset($_POST['member_philhealth_id'][$index]) ? $_POST['member_philhealth_id'][$index] : '';
                    $member_philhealth_membership_type = isset($_POST['member_philhealth_membership_type'][$index]) ? $_POST['member_philhealth_membership_type'][$index] : '';
                    $member_philhealth_category = isset($_POST['member_philhealth_category'][$index]) ? $_POST['member_philhealth_category'][$index] : '';
                    $member_last_menstrual_period = isset($_POST['member_last_menstrual_period'][$index]) ? $_POST['member_last_menstrual_period'][$index] : '';
                    $member_family_planning_method = isset($_POST['member_family_planning_method'][$index]) ? $_POST['member_family_planning_method'][$index] : '';
                    $member_using_fp_method = isset($_POST['member_using_fp_method'][$index]) ? $_POST['member_using_fp_method'][$index] : '';
                    $member_fp_method = isset($_POST['member_fp_method'][$index]) ? $_POST['member_fp_method'][$index] : '';
                    $member_fp_status = isset($_POST['member_fp_status'][$index]) ? $_POST['member_fp_status'][$index] : '';
                    $member_age_health_risk_group = isset($_POST['member_age_health_risk_group'][$index]) ? $_POST['member_age_health_risk_group'][$index] : '';
                    $member_educational_attainment = isset($_POST['member_educational_attainment'][$index]) ? $_POST['member_educational_attainment'][$index] : '';
                    $member_religion = isset($_POST['member_religion'][$index]) ? $_POST['member_religion'][$index] : '';
                    $member_quarter = isset($_POST['member_quarter'][$index]) ? $_POST['member_quarter'][$index] : '';
                    $member_bmi = isset($_POST['member_bmi'][$index]) ? (float)$_POST['member_bmi'][$index] : 0.00;

                    // Set missing fields to empty strings
                    $member_medical_history = '';
                    $member_id_type = '';
                    $member_remarks = '';

                    // Check duplicate for this member
                    $dup_stmt = $conn->prepare("
                        SELECT id FROM residents
                        WHERE lastname = ?
                          AND firstname = ?
                          AND middlename = ?
                          AND birthdate = ?
                          AND barangay_id = ?
                        LIMIT 1
                    ");

                    $dup_stmt->bind_param(
                        "ssssi",
                        $member_lastname,
                        $member_firstname,
                        $member_middlename,
                        $member_birthdate,
                        $barangay_id
                    );

                    $dup_stmt->execute();
                    $duplicate_result = $dup_stmt->get_result();

                    if ($duplicate_result->num_rows > 0) {
                        echo "<p style='color:red;'>⚠ Skipped duplicate: $member_firstname $member_lastname (Already exists)</p>";
                        continue; // skip insertion
                    }

                    // Calculate age
                    $member_age = 0;
                    if (!empty($member_birthdate)) {
                        try {
                            $member_age = date_diff(date_create($member_birthdate), date_create('today'))->y;
                        } catch (Exception $e) {
                            $member_age = 0;
                        }
                    }

                    $member_qr = uniqid('RES-');

                    echo "Inserting member: $member_firstname $member_lastname<br>";

                    // Insert member with all fields
                    $stmt = $conn->prepare("
                        INSERT INTO residents (
                            household_id, lastname, firstname, middlename, birthdate, age, sex, civil_status,
                            relationship_to_head, philhealth_id, philhealth_membership_type, philhealth_category,
                            medical_history, last_menstrual_period, using_fp_method, family_planning_method,
                            fp_method, fp_status, age_health_risk_group, religion, quarter,
                            occupation, educational_attainment, id_type, remarks, bmi, qr_code, barangay_id
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");

                    if (!$stmt) {
                        die("Prepare failed: " . $conn->error);
                    }

                    $stmt->bind_param(
                        "ssssissssssssssssssssssssdsi",
                        $household_id,
                        $member_lastname,
                        $member_firstname,
                        $member_middlename,
                        $member_birthdate,
                        $member_age,
                        $member_sex,
                        $member_civil_status,
                        $member_relationship,
                        $member_philhealth_id,
                        $member_philhealth_membership_type,
                        $member_philhealth_category,
                        $member_medical_history,
                        $member_last_menstrual_period,
                        $member_using_fp_method,
                        $member_family_planning_method,
                        $member_fp_method,
                        $member_fp_status,
                        $member_age_health_risk_group,
                        $member_religion,
                        $member_quarter,
                        $member_occupation,
                        $member_educational_attainment,
                        $member_id_type,
                        $member_remarks,
                        $member_bmi,
                        $member_qr,
                        $barangay_id
                    );

                    if ($stmt->execute()) {
                        echo "✓ Household member '$member_firstname $member_lastname' inserted successfully.<br>";
                    } else {
                        echo "✗ Error inserting household member: " . $stmt->error . "<br>";
                    }
                }
            }
        }

        if (!$members_added) {
            echo "No household members were added (array empty or all fields were blank).<br>";
        }

        $conn->commit();
        $_SESSION['success_message'] = "Household profile created successfully!";
        header("Location: household_profile.php");
        exit;

    } catch (Exception $e) {
        $conn->rollback();
        $error = "Error creating household profile: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Profiling Form - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #E9EEF5;
            display: flex;
            height: 100vh;
            overflow: hidden;
        }
        .sidebar {
            width: 250px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-right: 1px solid rgba(0, 0, 0, 0.1);
            display: flex;
            flex-direction: column;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            z-index: 1000;
        }
        .sidebar .logo {
            padding: 10px 0;
            text-align: center;
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
        }
        .sidebar .logo img {
            width: 190px;
            height: auto;
            max-height: 100px;
            object-fit: contain;
        }
        .sidebar nav {
            flex: 1;
            padding: 20px 0;
        }
        .sidebar nav a {
            display: flex;
            align-items: center;
            padding: 10px 12px;
            color: #666;
            text-decoration: none;
            transition: all 0.3s ease;
            position: relative;
        }
        .sidebar nav a:hover {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
            box-shadow: inset 0 0 10px rgba(59, 130, 246, 0.2);
        }
        .sidebar nav a.active {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
            border-right: 3px solid #3B82F6;
        }
        .sidebar nav a i {
            margin-right: 15px;
            width: 20px;
            text-align: center;
        }
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            margin-left: 250px;
        }
        .top-bar {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            padding: 15px 25px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        .top-bar .title h1 {
            font-size: 24px;
            color: #333;
            font-weight: 600;
        }
        .top-bar .title p {
            font-size: 14px;
            color: #666;
            margin-top: 5px;
        }
        .top-bar .indicators {
            display: flex;
            gap: 15px;
        }
        .top-bar .indicators i {
            font-size: 18px;
            color: #666;
            cursor: pointer;
            transition: color 0.3s ease;
        }
        .top-bar .indicators i:hover {
            color: #3B82F6;
        }
        .content {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
        }
        .card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 15px;
            margin-bottom: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .card h3 {
            font-size: 18px;
            color: #333;
            margin-bottom: 15px;
            font-weight: 600;
            border-bottom: 2px solid #3B82F6;
            padding-bottom: 10px;
        }
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        .form-group {
            margin-bottom: 10px;
        }
        .form-group label {
            display: block;
            margin-bottom: 3px;
            color: #333;
            font-weight: 500;
        }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.8);
            color: #333;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #3B82F6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        .checkbox-group {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 10px;
            margin-top: 10px;
        }
        .checkbox-group label {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: normal;
        }
        .two-column {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }
        .three-column {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 20px;
        }
        .table-container {
            overflow-x: auto;
        }
        .members-table {
            width: 100%;
            border-collapse: collapse;
            background: rgba(255, 255, 255, 0.8);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.1);
        }
        .members-table th, .members-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        .members-table th {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
            font-weight: 600;
        }
        .members-table tr:hover {
            background: rgba(59, 130, 246, 0.02);
        }
        .members-table input, .members-table select {
            width: 100%;
            min-width: 120px;
            padding: 12px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 6px;
            background: rgba(255, 255, 255, 0.95);
            font-size: 14px;
            min-height: 24px;
            box-sizing: border-box;
        }
        .members-table input[type="date"] {
            min-width: 140px;
        }
        .members-table select {
            min-width: 130px;
        }
        .members-table th {
            padding: 15px 12px;
            font-size: 13px;
            font-weight: 600;
            min-width: 120px;
        }
        .members-table td {
            padding: 15px 12px;
            min-width: 120px;
        }
        .members-table {
            table-layout: auto;
        }
        .add-member-btn, .remove-member-btn {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            transition: all 0.3s ease;
        }
        .add-member-btn {
            background: #10B981;
            color: white;
        }
        .add-member-btn:hover {
            background: #059669;
        }
        .remove-member-btn {
            background: #EF4444;
            color: white;
        }
        .remove-member-btn:hover {
            background: #DC2626;
        }
        .submit-btn {
            width: 100%;
            padding: 14px;
            background: #3B82F6;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 20px;
        }
        .submit-btn:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }
        .error {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid #EF4444;
            color: #EF4444;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid #10B981;
            color: #10B981;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .assets-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .compact-section h3 {
            margin-bottom: 10px;
            font-size: 16px;
        }
        .compact-section .add-member-btn {
            padding: 6px 12px;
            font-size: 11px;
        }
        .assets-card .add-member-btn, .assets-card .remove-member-btn {
            background: #dedede;
            color: #333333;
            border: 1px solid #dedede;
            border-radius: 4px;
            box-shadow: none;
        }
        .assets-card .add-member-btn:hover, .assets-card .remove-member-btn:hover {
            background: #cfcfcf;
        }
        @media (max-width: 768px) {
            .sidebar {
                width: 60px;
            }
            .sidebar .logo h2 {
                display: none;
            }
            .sidebar nav a span {
                display: none;
            }
            .content {
                padding: 15px;
            }
            .two-column {
                grid-template-columns: 1fr;
            }
            .form-row {
                grid-template-columns: 1fr;
            }
            .assets-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="../images/bpimrs-logo.png" alt="BPIMRS Logo">
        </div>
        <nav>
            <a href="dashboard.php">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="household_profile.php">
                <i class="fas fa-users"></i>
                <span>Household Profile</span>
            </a>
            <a href="#" class="active">
                <i class="fas fa-user-plus"></i>
                <span>Add Household</span>
            </a>
            <a href="../messages.php">
                <i class="fas fa-envelope"></i>
                <span>Messages</span>
            </a>
        </nav>
    </div>
    <div class="main-content">
        <div class="top-bar">
            <div class="title">
                <h1>Household Profiling Form</h1>
                <p><?php echo $barangay_name; ?> (<?php echo $municipality_name; ?>)</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <?php if (isset($error)): ?>
                <div class="error"><?php echo $error; ?></div>
            <?php endif; ?>
            <?php if (isset($success)): ?>
                <div class="success"><?php echo $success; ?></div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" onsubmit="return validateForm()">

                <!-- Verification Details -->
                <div class="card">
                    <h3>Verification Details</h3>
                    <div class="form-row" style="grid-template-columns: 1fr 1fr 1fr;">
                        <div class="form-group">
                            <label for="municipality_name">Municipality/City/District</label>
                            <input type="text" id="municipality_name" name="municipality_name" value="<?php echo $municipality_name; ?>" readonly>
                            <br>
                            <label for="province">Province</label>
                            <input type="text" id="province" name="province" value="Biliran" readonly>
                        </div>
                        <div class="form-group">
                            <label for="verified_by">Interviewed By *</label>
                            <input type="text" id="verified_by" name="verified_by" required>
                            <br>
                            <label for="position">Reviewed By *</label>
                            <input type="text" id="position" name="position" required>
                        </div>
                        <div class="form-group">
                            <label for="date_verified">Date Verified *</label>
                            <input type="date" id="date_verified" name="date_verified" required value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>

                </div>

                <!-- Household Information Section -->
                <div class="card">
                    <h3>Household Information</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="sitio_purok">Sitio/Purok *</label>
                            <input type="text" id="sitio_purok" name="sitio_purok" placeholder="Enter sitio/purok" required>
                        </div>
                        <div class="form-group">
                            <label for="barangay_name">Barangay *</label>
                            <input type="text" id="barangay_name" name="barangay_name" value="<?php echo $barangay_name; ?>" readonly>
                        </div>
                        <div class="form-group">
                            <label for="household_number">Household (HH) Number *</label>
                            <input type="text" id="household_number" name="household_number" placeholder="Enter household number" required>
                        </div>
                        <div class="form-group">
                            <label for="date_registered">Date of Registration *</label>
                            <input type="date" id="date_registered" name="date_registered" required value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="pwd_household_member">PWD HH Member *</label>
                            <select id="pwd_household_member" name="pwd_household_member" required>
                                <option value="">Select</option>
                                <option value="Yes">Yes</option>
                                <option value="No">No</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="pwd_id_card_number">PWD ID Card Number</label>
                            <input type="text" id="pwd_id_card_number" name="pwd_id_card_number" placeholder="Enter PWD ID if applicable">
                        </div>
                    </div>
                </div>



                <!-- Three-column layout for Respondent, Ethnicity, and Socioeconomic Status -->
                <div class="three-column">
                    <!-- Name of Respondent Section -->
                    <div class="card">
                        <h3>Name of Respondent</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="respondent_lastname">Last Name *</label>
                                <input type="text" id="respondent_lastname" name="respondent_lastname" required>
                            </div>
                            <div class="form-group">
                                <label for="respondent_firstname">First Name *</label>
                                <input type="text" id="respondent_firstname" name="respondent_firstname" required>
                            </div>
                            <div class="form-group">
                                <label for="respondent_middlename">Middle Name</label>
                                <input type="text" id="respondent_middlename" name="respondent_middlename">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="respondent_relationship_to_head">Relationship to HH Head *</label>
                                <select id="respondent_relationship_to_head" name="respondent_relationship_to_head" required>
                                    <option value="">Select</option>
                                    <option value="Head">Head</option>
                                    <option value="Spouse">Spouse</option>
                                    <option value="Son">Son</option>
                                    <option value="Daughter">Daughter</option>
                                    <option value="Others">Others</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Ethnicity Section -->
                    <div class="card">
                        <h3>Ethnicity</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="ethnicity">Ethnicity *</label>
                                <select id="ethnicity" name="ethnicity" required onchange="toggleIPTribe()">
                                    <option value="">Select</option>
                                    <option value="IP Household">IP Household</option>
                                    <option value="Non-IP">Non-IP</option>
                                </select>
                            </div>
                            <div class="form-group" id="ip_tribe_group" style="display: none;">
                                <label for="ip_tribe">If IP Household, specify Tribe</label>
                                <input type="text" id="ip_tribe" name="ip_tribe" placeholder="Enter tribe name">
                            </div>
                            <div class="form-group" id="ip_member_group" style="display: none;">
                                <label for="ip_household_member_name">Indicate the name of IP HH member</label>
                                <input type="text" id="ip_household_member_name" name="ip_household_member_name" placeholder="Enter IP member name">
                            </div>
                        </div>
                    </div>

                    <!-- Socioeconomic Status -->
                    <div class="card">
                        <h3>Socioeconomic Status</h3>
                        <div class="form-row">
                            <div class="form-group">
                                <label for="socioeconomic_status">Socioeconomic Status *</label>
                                <select id="socioeconomic_status" name="socioeconomic_status" required onchange="toggleNHTSNumber()">
                                    <option value="">Select</option>
                                    <option value="NHTS 4Ps">NHTS 4Ps</option>
                                    <option value="NHTS Non-4Ps">NHTS Non-4Ps</option>
                                    <option value="Non-NHTS">Non-NHTS</option>
                                </select>
                            </div>
                            <div class="form-group" id="nhts_number_group" style="display: none;">
                                <label for="nhts_household_number">If NHTS, specify Household Number</label>
                                <input type="text" id="nhts_household_number" name="nhts_household_number" placeholder="Enter NHTS household number">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Household Members -->
                <div class="card">
                    <h3>Name of Household Members</h3>
                    <div class="table-container">
                        <table class="members-table" id="membersTable">
                            <thead>
                                <tr>
                                    <th>Last Name</th>
                                    <th>First Name</th>
                                    <th>Middle Name</th>
                                    <th>Relationship to HH Head</th>
                                    <th>Date of Birth</th>
                                    <th>Sex</th>
                                    <th>Age</th>
                                    <th>Civil Status</th>
                                    <th>Educational Attainment</th>
                                    <th>Religion</th>
                                    <th>PhilHealth ID Number</th>
                                    <th>Membership Type</th>
                                    <th>PhilHealth Category</th>
                                    <th>Last Menstrual Period (if woman)</th>
                                    <th>WRA-Family Planning Method Used</th>
                                    <th>WRA-FP Status</th>
                                    <th>BMI (all ages)</th>
                                    <th>Age Classification</th>
                                    <th>Health Risk Group</th>
                                    <th>Occupation</th>
                                    <th>Quarter</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="membersBody">
                                <!-- Members will be added here -->
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="add-member-btn" onclick="addMember()">
                        <i class="fas fa-plus"></i> Add Member
                    </button>
                </div>

                <!-- Environmental Health Data -->
                <div class="card">
                    <h3>Environmental Health Data</h3>
                    <div class="form-row" style="grid-template-columns: 1fr 1fr 1fr;">
                        <div class="form-group">
                            <label for="type_of_water_supply">Type of Water Supply *</label>
                            <select id="type_of_water_supply" name="type_of_water_supply" required>
                                <option value="">-- Select --</option>
                                <option value="Level I – Point Source">Level I – Point Source</option>
                                <option value="Level II – Communal">Level II – Communal</option>
                                <option value="Level III – Individual Connection">Level III – Individual Connection</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="drainage">Drainage *</label>
                            <select id="drainage" name="drainage" required>
                                <option value="">Select</option>
                                <option value="Open">Open</option>
                                <option value="Closed">Closed</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="shelter">Shelter *</label>
                            <select id="shelter" name="shelter" required>
                                <option value="">Select</option>
                                <option value="Owned">Owned</option>
                                <option value="Shared">Shared</option>
                                <option value="Rent">Rent</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row" style="grid-template-columns: 1fr 1fr 1fr;">
                        <div class="form-group">
                            <label for="source_of_water_supply">Source of Water Supply *</label>
                            <select id="source_of_water_supply" name="source_of_water_supply" required onchange="toggleWaterSupplyOther()">
                                <option value="">Select</option>
                                <option value="Pipe">Pipe</option>
                                <option value="Deep Wells">Deep Wells</option>
                                <option value="Spring">Spring</option>
                                <option value="Others">Others</option>
                            </select>
                            <div class="form-group" id="water_supply_other_group" style="display: none;">
                                <label for="source_of_water_supply_other">Specify Other Source</label>
                                <input type="text" id="source_of_water_supply_other" name="source_of_water_supply_other" placeholder="Enter other source">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="toilet_facility">Toilet Facility *</label>
                            <select id="toilet_facility" name="toilet_facility" required>
                                <option value="">Select</option>
                                <option value="Owned">Owned</option>
                                <option value="Shared">Shared</option>
                                <option value="Without Toilet">Without Toilet</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="type_of_shelter">Type of Shelter *</label>
                            <select id="type_of_shelter" name="type_of_shelter" required onchange="toggleShelterOther()">
                                <option value="">Select</option>
                                <option value="Concrete">Concrete</option>
                                <option value="Semi-Concrete">Semi-Concrete</option>
                                <option value="Nipa/Bamboo">Nipa/Bamboo</option>
                                <option value="Wood">Wood</option>
                                <option value="Barong-barong">Barong-barong</option>
                                <option value="Others">Others</option>
                            </select>
                            <div class="form-group" id="shelter_other_group" style="display: none;">
                                <label for="type_of_shelter_other">Specify Other Type</label>
                                <input type="text" id="type_of_shelter_other" name="type_of_shelter_other" placeholder="Enter other type">
                            </div>
                        </div>
                    </div>
                    <div class="form-row" style="grid-template-columns: 1fr 1fr 1fr;">
                        <div class="form-group">
                            <label for="solid_waste_management">Solid Waste Management *</label>
                            <select id="solid_waste_management" name="solid_waste_management" required>
                                <option value="">Select</option>
                                <option value="A — Waste segregation">A — Waste segregation</option>
                                <option value="B — Backyard composting">B — Backyard composting</option>
                                <option value="C — Recycling/reuse">C — Recycling/reuse</option>
                                <option value="D — Municipal collection">D — Municipal collection</option>
                                <option value="E — Others">E — Others</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="type_of_toilet_facility">Type of Toilet Facility *</label>
                            <select id="type_of_toilet_facility" name="type_of_toilet_facility" required>
                                <option value="">-- Select --</option>
                                <option value="Pour-flush type connected to septic tank">Pour-flush type connected to septic tank</option>
                                <option value="Pour-flush toilet connected to septic tank and sewerage system">Pour-flush toilet connected to septic tank and sewerage system</option>
                                <option value="Ventilated Pit Latrine (VIP)">Ventilated Pit Latrine (VIP)</option>
                                <option value="Water-sealed toilet">Water-sealed toilet</option>
                                <option value="Overhung latrine">Overhung latrine</option>
                                <option value="Open pit latrine">Open pit latrine</option>
                                <option value="Without toilet">Without toilet</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <!-- Empty third column -->
                        </div>
                    </div>
                </div>

                <div class="card assets-card">
                    <h3>Household Assets and Income Sources</h3>
                    <div class="assets-grid">
                        <div>
                            <div class="compact-section">
                                <h3>Agricultural Products</h3>
                                <div class="table-container">
                                    <table class="members-table" id="agriculturalTable">
                                        <thead>
                                            <tr>
                                                <th>Product Type</th>
                                                <th>Quantity</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="agriculturalBody">
                                            <!-- Rows will be added here -->
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" class="add-member-btn" onclick="addAgricultural()">
                                    <i class="fas fa-plus"></i> Add Agricultural Product
                                </button>
                            </div>
                            <hr style="margin: 15px 0; border: none; border-top: 1px solid rgba(0, 0, 0, 0.1);">
                            <div class="compact-section">
                                <h3>Other Products</h3>
                                <div class="table-container">
                                    <table class="members-table" id="otherProductsTable">
                                        <thead>
                                            <tr>
                                                <th>Product Type</th>
                                                <th>Quantity</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="otherProductsBody">
                                            <!-- Rows will be added here -->
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" class="add-member-btn" onclick="addOtherProduct()">
                                    <i class="fas fa-plus"></i> Add Other Product
                                </button>
                            </div>
                            <hr style="margin: 15px 0; border: none; border-top: 1px solid rgba(0, 0, 0, 0.1);">
                            <div class="compact-section">
                                <h3>Means of Communication</h3>
                                <div class="table-container">
                                    <table class="members-table" id="communicationTable">
                                        <thead>
                                            <tr>
                                                <th>Type</th>
                                                <th>Quantity</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="communicationBody">
                                            <!-- Rows will be added here -->
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" class="add-member-btn" onclick="addCommunication()">
                                    <i class="fas fa-plus"></i> Add Communication
                                </button>
                            </div>
                            <hr style="margin: 15px 0; border: none; border-top: 1px solid rgba(0, 0, 0, 0.1);">
                            <div class="compact-section">
                                <h3>Means of Transportation</h3>
                                <div class="table-container">
                                    <table class="members-table" id="transportationTable">
                                        <thead>
                                            <tr>
                                                <th>Type</th>
                                                <th>Quantity</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="transportationBody">
                                            <!-- Rows will be added here -->
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" class="add-member-btn" onclick="addTransportation()">
                                    <i class="fas fa-plus"></i> Add Transportation
                                </button>
                            </div>
                        </div>
                        <div>
                            <div class="compact-section">
                                <h3>Means of Cooking</h3>
                                <div class="table-container">
                                    <table class="members-table" id="cookingTable">
                                        <thead>
                                            <tr>
                                                <th>Type</th>
                                                <th>Quantity</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="cookingBody">
                                            <!-- Rows will be added here -->
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" class="add-member-btn" onclick="addCooking()">
                                    <i class="fas fa-plus"></i> Add Cooking Method
                                </button>
                            </div>
                            <hr style="margin: 15px 0; border: none; border-top: 1px solid rgba(0, 0, 0, 0.1);">
                            <div class="compact-section">
                                <h3>Appliances</h3>
                                <div class="table-container">
                                    <table class="members-table" id="appliancesTable">
                                        <thead>
                                            <tr>
                                                <th>Type</th>
                                                <th>Quantity</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="appliancesBody">
                                            <!-- Rows will be added here -->
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" class="add-member-btn" onclick="addAppliance()">
                                    <i class="fas fa-plus"></i> Add Appliance
                                </button>
                            </div>
                            <hr style="margin: 15px 0; border: none; border-top: 1px solid rgba(0, 0, 0, 0.1);">
                            <div class="compact-section">
                                <h3>Source of Income</h3>
                                <div class="table-container">
                                    <table class="members-table" id="incomeTable">
                                        <thead>
                                            <tr>
                                                <th>Type</th>
                                                <th>Quantity</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="incomeBody">
                                            <!-- Rows will be added here -->
                                        </tbody>
                                    </table>
                                </div>
                                <button type="button" class="add-member-btn" onclick="addIncome()">
                                    <i class="fas fa-plus"></i> Add Income Source
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Gender and Society -->
                <div class="card">
                    <h3>Gender and Society</h3>
                    <div class="table-container">
                        <table class="members-table" id="genderTable">
                            <thead>
                                <tr>
                                    <th>Gender Identity</th>
                                    <th>Custom Identity</th>
                                    <th>Quantity</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="genderBody">
                                <!-- Rows will be added here -->
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="add-member-btn" onclick="addGenderIdentity()">
                        <i class="fas fa-plus"></i> Add Gender Identity
                    </button>
                </div>

                <!-- With Animals -->
                <div class="card">
                    <h3>With Animals</h3>
                    <div class="table-container">
                        <table class="members-table" id="animalsTable">
                            <thead>
                                <tr>
                                    <th>Animal Species</th>
                                    <th>Name of Animal</th>
                                    <th>Male</th>
                                    <th>Female</th>
                                    <th>Vaccinated</th>
                                    <th>Not Vaccinated</th>
                                    <th>Quantity</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="animalsBody">
                                <!-- Rows will be added here -->
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="add-member-btn" onclick="addAnimal()">
                        <i class="fas fa-plus"></i> Add Animal
                    </button>
                </div>

                <!-- Socio-Economic Information -->
                <div class="card">
                    <h3>Socio-Economic Information</h3>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="monthly_income">Monthly Household Income (₱)</label>
                            <input type="number" id="monthly_income" name="monthly_income" step="0.01" placeholder="0.00">
                        </div>
                        <div class="form-group">
                            <label for="monthly_expenses">Monthly Household Expenses (₱)</label>
                            <input type="number" id="monthly_expenses" name="monthly_expenses" step="0.01" placeholder="0.00">
                        </div>
                        <div class="form-group">
                            <label for="primary_income_source">Primary Income Source</label>
                            <input type="text" id="primary_income_source" name="primary_income_source" placeholder="e.g., Farming, Employment, Business">
                        </div>
                        <div class="form-group">
                            <label for="secondary_income_source">Secondary Income Source</label>
                            <input type="text" id="secondary_income_source" name="secondary_income_source" placeholder="e.g., Remittance, Pension">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Government Program Beneficiary</label>
                        <div class="checkbox-group">
                            <label><input type="checkbox" name="government_beneficiaries[]" value="4Ps"> 4Ps</label>
                            <label><input type="checkbox" name="government_beneficiaries[]" value="Senior Citizen"> Senior Citizen</label>
                            <label><input type="checkbox" name="government_beneficiaries[]" value="PWD"> PWD</label>
                            <label><input type="checkbox" name="government_beneficiaries[]" value="Solo Parent"> Solo Parent</label>
                            <label><input type="checkbox" name="government_beneficiaries[]" value="Others"> Others</label>
                        </div>
                    </div>
                </div>

                <button type="submit" class="submit-btn">Save Household Profile</button>
            </form>
        </div>
    </div>

    <script>

        // Add Animal
        function addAnimal() {
            const tbody = document.getElementById('animalsBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'animal_species[]';
            select.innerHTML = '<option value="">Select</option><option value="Dogs">Dogs</option><option value="Pig">Pig</option><option value="Goat">Goat</option><option value="Cows">Cows</option><option value="Horse">Horse</option><option value="Cat">Cat</option><option value="Carabaos">Carabaos</option><option value="Ducks">Ducks</option><option value="Chicken">Chicken</option><option value="Birds">Birds</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'animal_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input2 = document.createElement('input');
            input2.type = 'text';
            input2.name = 'animal_name[]';
            input2.placeholder = 'Name of Animal';
            td2.appendChild(input2);
            const td3 = row.insertCell();
            const input3 = document.createElement('input');
            input3.type = 'number';
            input3.name = 'animal_male[]';
            input3.min = '0';
            input3.value = '0';
            input3.placeholder = 'Male';
            td3.appendChild(input3);
            const td4 = row.insertCell();
            const input4 = document.createElement('input');
            input4.type = 'number';
            input4.name = 'animal_female[]';
            input4.min = '0';
            input4.value = '0';
            input4.placeholder = 'Female';
            td4.appendChild(input4);
            const td5 = row.insertCell();
            const input5 = document.createElement('input');
            input5.type = 'number';
            input5.name = 'animal_vaccinated[]';
            input5.min = '0';
            input5.value = '0';
            input5.placeholder = 'Vaccinated';
            td5.appendChild(input5);
            const td6 = row.insertCell();
            const input6 = document.createElement('input');
            input6.type = 'number';
            input6.name = 'animal_not_vaccinated[]';
            input6.min = '0';
            input6.value = '0';
            input6.placeholder = 'Not Vaccinated';
            td6.appendChild(input6);
            const td7 = row.insertCell();
            const input7 = document.createElement('input');
            input7.type = 'number';
            input7.name = 'animal_quantity[]';
            input7.min = '0';
            input7.value = '0';
            input7.placeholder = 'Quantity';
            td7.appendChild(input7);
            const td8 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td8.appendChild(button);
        }

        // Add Agricultural Product
        function addAgricultural() {
            const tbody = document.getElementById('agriculturalBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'agricultural_type[]';
            select.innerHTML = '<option value="">Select</option><option value="Rice">Rice</option><option value="Corn">Corn</option><option value="Root crops (camote, cassava, gabi, etc.)">Root crops (camote, cassava, gabi, etc.)</option><option value="Vegetables (tomato, squash, etc.)">Vegetables (tomato, squash, etc.)</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'agricultural_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'number';
            input.name = 'agricultural_qty[]';
            input.min = '0';
            input.value = '0';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td3.appendChild(button);
        }

        // Add Other Product
        function addOtherProduct() {
            const tbody = document.getElementById('otherProductsBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'other_product_type[]';
            select.innerHTML = '<option value="">Select</option><option value="Fish">Fish</option><option value="Seaweeds">Seaweeds</option><option value="Rattan">Rattan</option><option value="Charcoal/Firewood">Charcoal/Firewood</option><option value="Wild Bamboos">Wild Bamboos</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'other_product_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'number';
            input.name = 'other_product_qty[]';
            input.min = '0';
            input.value = '0';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td3.appendChild(button);
        }

        // Add Communication
        function addCommunication() {
            const tbody = document.getElementById('communicationBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'communication_type[]';
            select.innerHTML = '<option value="">Select</option><option value="Cellular Phone">Cellular Phone</option><option value="Telephone">Telephone</option><option value="Handheld Radio">Handheld Radio</option><option value="Social Media">Social Media</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'communication_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'number';
            input.name = 'communication_qty[]';
            input.min = '0';
            input.value = '0';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td3.appendChild(button);
        }

        // Add Transportation
        function addTransportation() {
            const tbody = document.getElementById('transportationBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'transportation_type[]';
            select.innerHTML = '<option value="">Select</option><option value="Buses">Buses</option><option value="Car">Car</option><option value="Tricycle">Tricycle</option><option value="Motorcycle">Motorcycle</option><option value="Pump boat">Pump boat</option><option value="Sikad">Sikad</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'transportation_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'number';
            input.name = 'transportation_qty[]';
            input.min = '0';
            input.value = '0';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td3.appendChild(button);
        }

        // Add Cooking
        function addCooking() {
            const tbody = document.getElementById('cookingBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'cooking_type[]';
            select.innerHTML = '<option value="">Select</option><option value="LPG / Gas Stove">LPG / Gas Stove</option><option value="Electric / Induction Stove">Electric / Induction Stove</option><option value="Firewood">Firewood</option><option value="Butane">Butane</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'cooking_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'number';
            input.name = 'cooking_qty[]';
            input.min = '0';
            input.value = '0';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td3.appendChild(button);
        }

        // Add Appliance
        function addAppliance() {
            const tbody = document.getElementById('appliancesBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'appliance_type[]';
            select.innerHTML = '<option value="">Select</option><option value="Television">Television</option><option value="Stereo / Radio">Stereo / Radio</option><option value="Refrigerator">Refrigerator</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'appliance_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'number';
            input.name = 'appliance_qty[]';
            input.min = '0';
            input.value = '0';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td3.appendChild(button);
        }

        // Add Income
        function addIncome() {
            const tbody = document.getElementById('incomeBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'income_type[]';
            select.innerHTML = '<option value="">Select</option><option value="Government Employed">Government Employed</option><option value="Private Enterprises">Private Enterprises</option><option value="Family Business">Family Business</option><option value="Farming">Farming</option><option value="Self-employed">Self-employed</option><option value="Over-sea Contractual Workers">Over-sea Contractual Workers</option><option value="Pursuit of Profession">Pursuit of Profession</option><option value="Others">Others</option>';
            select.onchange = function() { toggleOtherInput(this, 'income_other'); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'number';
            input.name = 'income_qty[]';
            input.min = '0';
            input.value = '0';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td3.appendChild(button);
        }

        // Add Gender Identity
        function addGenderIdentity() {
            const tbody = document.getElementById('genderBody');
            const row = tbody.insertRow();
            const td1 = row.insertCell();
            const select = document.createElement('select');
            select.name = 'gender_identity[]';
            select.innerHTML = '<option value="">Select</option><option value="Lesbian">Lesbian</option><option value="Gay">Gay</option><option value="Bisexual">Bisexual</option><option value="Transgender">Transgender</option><option value="Queer/Questioning">Queer/Questioning</option><option value="Others">Others</option>';
            select.onchange = function() { toggleGenderOtherInput(this); };
            td1.appendChild(select);
            const td2 = row.insertCell();
            const input = document.createElement('input');
            input.type = 'text';
            input.name = 'gender_custom[]';
            input.placeholder = 'Specify Other';
            input.style.display = 'none';
            td2.appendChild(input);
            const td3 = row.insertCell();
            const inputQty = document.createElement('input');
            inputQty.type = 'number';
            inputQty.name = 'gender_qty[]';
            inputQty.min = '0';
            inputQty.value = '0';
            td3.appendChild(inputQty);
            const td4 = row.insertCell();
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'remove-member-btn';
            button.onclick = function() { removeRow(this); };
            button.textContent = 'Remove';
            td4.appendChild(button);
        }

        // Toggle Gender Other Input
        function toggleGenderOtherInput(selectElement) {
            const row = selectElement.closest('tr');
            const otherInput = row.querySelector('input[name="gender_custom[]"]');
            if (selectElement.value === 'Others') {
                otherInput.style.display = 'block';
            } else {
                otherInput.style.display = 'none';
            }
        }

        // Toggle Other Input
        function toggleOtherInput(selectElement, otherClass) {
            const row = selectElement.closest('tr');
            let otherInput = row.querySelector('.' + otherClass);
            if (selectElement.value === 'Others') {
                if (!otherInput) {
                    otherInput = document.createElement('input');
                    otherInput.type = 'text';
                    otherInput.className = otherClass;
                    otherInput.placeholder = 'Specify Other';
                    otherInput.name = selectElement.name.replace('_type', '_other');
                    selectElement.parentNode.appendChild(otherInput);
                }
                otherInput.style.display = 'block';
            } else {
                if (otherInput) {
                    otherInput.style.display = 'none';
                }
            }
        }

        // Remove Row
        function removeRow(button) {
            const row = button.closest('tr');
            row.remove();
        }

        // Calculate head age
        function calculateHeadAge() {
            const birthdate = document.getElementById('head_birthdate').value;
            if (birthdate) {
                const age = new Date().getFullYear() - new Date(birthdate).getFullYear();
                document.getElementById('head_age').value = age;
            }
        }

        // Add household member
        function addMember() {
            const tbody = document.getElementById('membersBody');
            const row = tbody.insertRow();

            // Last Name
            const td1 = row.insertCell();
            const input1 = document.createElement('input');
            input1.type = 'text';
            input1.name = 'member_lastname[]';
            input1.placeholder = 'Last Name';
            input1.required = true;
            td1.appendChild(input1);

            // First Name
            const td2 = row.insertCell();
            const input2 = document.createElement('input');
            input2.type = 'text';
            input2.name = 'member_firstname[]';
            input2.placeholder = 'First Name';
            input2.required = true;
            td2.appendChild(input2);

            // Middle Name
            const td3 = row.insertCell();
            const input3 = document.createElement('input');
            input3.type = 'text';
            input3.name = 'member_middlename[]';
            input3.placeholder = 'Middle Name';
            td3.appendChild(input3);

            // Relationship
            const td4 = row.insertCell();
            const select4 = document.createElement('select');
            select4.name = 'member_relationship[]';
            select4.required = true;
            select4.innerHTML = '<option value="">Select</option><option value="Head">Head</option><option value="Spouse">Spouse</option><option value="Son">Son</option><option value="Daughter">Daughter</option><option value="Others">Others</option>';
            td4.appendChild(select4);

            // Date of Birth
            const td5 = row.insertCell();
            const input5 = document.createElement('input');
            input5.type = 'date';
            input5.name = 'member_birthdate[]';
            input5.required = true;
            input5.onchange = function() { calculateMemberAge(this); };
            td5.appendChild(input5);

            // Sex
            const td6 = row.insertCell();
            const select6 = document.createElement('select');
            select6.name = 'member_sex[]';
            select6.required = true;
            select6.onchange = function() { toggleWRAFields(this); };
            select6.innerHTML = '<option value="">Sex</option><option value="Male">Male</option><option value="Female">Female</option>';
            td6.appendChild(select6);

            // Age
            const td7 = row.insertCell();
            const input7 = document.createElement('input');
            input7.type = 'number';
            input7.name = 'member_age[]';
            input7.readOnly = true;
            td7.appendChild(input7);

            // Civil Status
            const td8 = row.insertCell();
            const select8 = document.createElement('select');
            select8.name = 'member_civil_status[]';
            select8.required = true;
            select8.innerHTML = '<option value="">Status</option><option value="Single">Single</option><option value="Married">Married</option><option value="Widowed">Widowed</option><option value="Separated">Separated</option><option value="Cohabitation">Cohabitation</option>';
            td8.appendChild(select8);

            // Educational Attainment
            const td9 = row.insertCell();
            const select9 = document.createElement('select');
            select9.name = 'member_educational_attainment[]';
            select9.innerHTML = '<option value="">Select</option><option value="N">None</option><option value="K">Kinder</option><option value="ES">Elem Student</option><option value="EG">Elem Graduate</option><option value="HS">High School Student</option><option value="HG">High School Graduate</option><option value="V">Vocational Course</option><option value="CU">College Undergrad</option><option value="CG">College Graduate</option><option value="PG">Postgraduate</option>';
            td9.appendChild(select9);

            // Religion
            const td10 = row.insertCell();
            const input10 = document.createElement('input');
            input10.type = 'text';
            input10.name = 'member_religion[]';
            input10.placeholder = 'Religion';
            td10.appendChild(input10);

            // PhilHealth ID
            const td11 = row.insertCell();
            const input11 = document.createElement('input');
            input11.type = 'text';
            input11.name = 'member_philhealth_id[]';
            input11.placeholder = 'PhilHealth ID';
            td11.appendChild(input11);

            // Membership Type
            const td12 = row.insertCell();
            const select12 = document.createElement('select');
            select12.name = 'member_philhealth_membership_type[]';
            select12.innerHTML = '<option value="">Type</option><option value="M">Member</option><option value="D">Dependent</option>';
            td12.appendChild(select12);

            // PhilHealth Category
            const td13 = row.insertCell();
            const select13 = document.createElement('select');
            select13.name = 'member_philhealth_category[]';
            select13.innerHTML = '<option value="">Category</option><option value="FEG">FEG</option><option value="FEP">FEP</option><option value="IE">IE</option><option value="N">N</option><option value="SC">SC</option><option value="IP">IP</option><option value="U">U</option>';
            td13.appendChild(select13);

            // Last Menstrual Period (LMP)
            const td14 = row.insertCell();
            const input14 = document.createElement('input');
            input14.type = 'date';
            input14.name = 'member_last_menstrual_period[]';
            input14.placeholder = 'MM/DD/YYYY';
            td14.appendChild(input14);

            // Family Planning Method Used
            const td15 = row.insertCell();
            const select15 = document.createElement('select');
            select15.name = 'member_family_planning_method[]';
            select15.innerHTML = '<option value="">Select</option><option value="None">None</option><option value="COC">COC</option><option value="POP">POP</option><option value="Injectables">Injectables</option><option value="IUD">IUD</option><option value="Condom">Condom</option><option value="LAM">LAM</option><option value="BTL">BTL</option><option value="Implant">Implant</option><option value="BDM">BDM</option><option value="DPT">DPT</option><option value="Withdrawal">Withdrawal</option><option value="Others">Others</option>';
            td15.appendChild(select15);

            // FP Status
            const td16 = row.insertCell();
            const select16 = document.createElement('select');
            select16.name = 'member_fp_status[]';
            select16.innerHTML = '<option value="">Select</option><option value="NA">NA – New Acceptor</option><option value="CU">CU – Current User</option><option value="CM">CM – Changing Method</option><option value="CC">CC – Changing Clinic</option><option value="DO">DO – Dropout</option><option value="R">R – Restarter</option>';
            td16.appendChild(select16);

            // BMI (all ages)
            const td17 = row.insertCell();
            const input17 = document.createElement('input');
            input17.type = 'number';
            input17.name = 'member_bmi[]';
            input17.placeholder = 'BMI';
            input17.step = '0.01';
            input17.min = '0';
            td17.appendChild(input17);

            // Age Classification
            const td18 = row.insertCell();
            const select18 = document.createElement('select');
            select18.name = 'member_age_classification[]';
            select18.innerHTML = '<option value="">Select</option><option value="Newborn">Newborn (0–28 days)</option><option value="Infant">Infant (29 days–11 months)</option><option value="Under-five">Under-five (1–4 y.o.)</option><option value="School Age">School Age (5–9 y.o.)</option><option value="Adolescent">Adolescent (10–19 y.o.)</option><option value="Adult">Adult (20–59 y.o.)</option><option value="Senior Citizen">Senior Citizen (60+ y.o.)</option>';
            td18.appendChild(select18);

            // Health Risk Group
            const td19 = row.insertCell();
            const select19 = document.createElement('select');
            select19.name = 'member_health_risk_group[]';
            select19.innerHTML = '<option value="">Select</option><option value="Pregnant">Pregnant</option><option value="Postpartum">Postpartum</option><option value="Mental Health patient">Mental Health patient</option><option value="Hypertensive">Hypertensive</option><option value="Person with Disability">Person with Disability</option><option value="TB Presumptive">TB Presumptive</option><option value="Adolescent Pregnant">Adolescent Pregnant</option><option value="Skin Disease">Skin Disease</option><option value="Diabetes Mellitus">Diabetes Mellitus</option><option value="Cancer">Cancer</option><option value="TB Positive">TB Positive</option>';
            td19.appendChild(select19);

            // Women of Reproductive Age (conditional field) - add to same cell as Health Risk Group
            const wraContainer = document.createElement('div');
            wraContainer.className = 'wra-fields';
            wraContainer.style.display = 'none';
            wraContainer.style.marginTop = '5px';
            const selectWRA = document.createElement('select');
            selectWRA.name = 'member_using_fp_method[]';
            selectWRA.innerHTML = '<option value="">Using FP?</option><option value="Yes">Yes</option><option value="No">No</option>';
            wraContainer.appendChild(selectWRA);
            wraContainer.appendChild(document.createElement('br'));
            const inputWRA = document.createElement('input');
            inputWRA.type = 'text';
            inputWRA.name = 'member_fp_method[]';
            inputWRA.placeholder = 'FP Method';
            inputWRA.style.marginTop = '5px';
            wraContainer.appendChild(inputWRA);
            td19.appendChild(wraContainer);

            // Occupation
            const td20 = row.insertCell();
            const input20 = document.createElement('input');
            input20.type = 'text';
            input20.name = 'member_occupation[]';
            input20.placeholder = 'Occupation';
            td20.appendChild(input20);

            // Quarter
            const td21 = row.insertCell();
            const select21 = document.createElement('select');
            select21.name = 'member_quarter[]';
            select21.innerHTML = '<option value="">Quarter</option><option value="1st Quarter">1st Quarter</option><option value="2nd Quarter">2nd Quarter</option><option value="3rd Quarter">3rd Quarter</option><option value="4th Quarter">4th Quarter</option>';
            td21.appendChild(select21);

            // Action
            const td22 = row.insertCell();
            const button22 = document.createElement('button');
            button22.type = 'button';
            button22.className = 'remove-member-btn';
            button22.onclick = function() { removeMember(this); };
            button22.textContent = 'Remove';
            td22.appendChild(button22);
        }

        // Toggle WRA fields based on sex
        function toggleWRAFields(selectElement) {
            const row = selectElement.closest('tr');
            const wraFields = row.querySelector('.wra-fields');
            if (selectElement.value === 'F') {
                wraFields.style.display = 'block';
            } else {
                wraFields.style.display = 'none';
            }
        }

        // Toggle Water Supply Other
        function toggleWaterSupplyOther() {
            const sourceOfWaterSupply = document.getElementById('source_of_water_supply').value;
            const waterSupplyOtherGroup = document.getElementById('water_supply_other_group');

            if (sourceOfWaterSupply === 'Others') {
                waterSupplyOtherGroup.style.display = 'block';
            } else {
                waterSupplyOtherGroup.style.display = 'none';
            }
        }

        // Toggle Shelter Other
        function toggleShelterOther() {
            const typeOfShelter = document.getElementById('type_of_shelter').value;
            const shelterOtherGroup = document.getElementById('shelter_other_group');

            if (typeOfShelter === 'Others') {
                shelterOtherGroup.style.display = 'block';
            } else {
                shelterOtherGroup.style.display = 'none';
            }
        }

        // Calculate member age
        function calculateMemberAge(element) {
            const row = element.closest('tr');
            const birthdate = element.value;
            const ageInput = row.querySelector('input[name="member_age[]"]');

            if (birthdate) {
                const age = new Date().getFullYear() - new Date(birthdate).getFullYear();
                ageInput.value = age;
            }
        }

        // Remove household member
        function removeMember(button) {
            const row = button.closest('tr');
            row.remove();
        }

        // Form validation
        function validateForm() {
            // Ensure member arrays exist even if no members were added
            const membersBody = document.getElementById('membersBody');
            const rows = membersBody.getElementsByTagName('tr');

            if (rows.length === 0) {
                // Create hidden inputs to ensure arrays exist in POST
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'member_lastname[]';
                hiddenInput.value = '';
                document.querySelector('form').appendChild(hiddenInput);
            }

            // Check household information
            const householdNumber = document.getElementById('household_number').value.trim();
            const dateRegistered = document.getElementById('date_registered').value;
            const sitioPurok = document.getElementById('sitio_purok').value.trim();
            const pwdHouseholdMember = document.getElementById('pwd_household_member').value;
            const respondentLastname = document.getElementById('respondent_lastname').value.trim();
            const respondentFirstname = document.getElementById('respondent_firstname').value.trim();
            const respondentRelationship = document.getElementById('respondent_relationship_to_head').value;
            const ethnicity = document.getElementById('ethnicity').value;
            const socioeconomicStatus = document.getElementById('socioeconomic_status').value;
            const waterSource = document.getElementById('water_source').value;
            const sanitationType = document.getElementById('sanitation_type').value;
            const solidWasteManagement = document.getElementById('solid_waste_management').value;

            if (!householdNumber || !dateRegistered || !sitioPurok || !pwdHouseholdMember || !respondentLastname || !respondentFirstname || !respondentRelationship || !ethnicity || !socioeconomicStatus || !waterSource || !sanitationType || !solidWasteManagement) {
                alert('Please fill in all required household information fields.');
                return false;
            }

            // Check verification details
            const verifiedBy = document.getElementById('verified_by').value.trim();
            const position = document.getElementById('position').value.trim();
            const dateVerified = document.getElementById('date_verified').value;

            if (!verifiedBy || !position || !dateVerified) {
                alert('Please fill in all required verification details.');
                return false;
            }

            return true;
        }
    </script>
</body>
</html>