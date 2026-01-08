<?php
session_start();
$municipality_name = $_SESSION['municipality_id'];
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'municipal') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

// Get municipality details
$mun_id = $_SESSION['municipality_id'];
$stmt = $conn->prepare("SELECT * FROM municipalities WHERE id = ?");
$stmt->bind_param("i", $mun_id);
if (!$stmt->execute()) {
    die("Execute failed: " . $stmt->error);
}
$municipalities = $stmt->get_result();
if (!$municipalities) {
    die("Get result failed: " . $stmt->error);
}

// Get municipality name for display
$municipality = $municipalities->fetch_assoc();
$municipality_name = $municipality['name'];

// Function to safely execute queries
function safeQuery($conn, $query, $default = 0) {
    $result = $conn->query($query);
    if (!$result) {
        error_log("Query failed: " . $conn->error . " - Query: " . $query);
        return $default;
    }
    $data = $result->fetch_assoc();
    return $data['count'] ?? $default;
}

// Get stats for charts (aggregated across all barangays in municipality)
// Total residents (sum across all barangays)
$total_residents = safeQuery($conn, "
    SELECT COUNT(*) as count 
    FROM residents r 
    JOIN barangays b ON r.barangay_id = b.id 
    WHERE b.municipality_id = $mun_id
", 0);

// Total clearances (sum across all barangays)
$total_clearances = safeQuery($conn, "
    SELECT COUNT(*) as count 
    FROM clearances c 
    JOIN barangays b ON c.barangay_id = b.id 
    WHERE b.municipality_id = $mun_id
", 0);

// Total barangays
$total_barangays = safeQuery($conn, "
    SELECT COUNT(*) as count 
    FROM barangays 
    WHERE municipality_id = $mun_id
", 0);

// Household statistics aggregated across municipality
$total_households = safeQuery($conn, "
    SELECT COUNT(*) as count 
    FROM households h 
    JOIN barangays b ON h.barangay_id = b.id 
    WHERE b.municipality_id = $mun_id
", 0);

$average_household_size = $total_households > 0 ? round($total_residents / $total_households, 2) : 0;

// Household size distribution aggregated across municipality
$household_size_result = $conn->query("
    SELECT
        CASE
            WHEN member_count = 1 THEN '1 Member'
            WHEN member_count = 2 THEN '2 Members'
            WHEN member_count = 3 THEN '3 Members'
            WHEN member_count = 4 THEN '4 Members'
            WHEN member_count = 5 THEN '5 Members'
            WHEN member_count = 6 THEN '6 Members'
            WHEN member_count = 7 THEN '7 Members'
            WHEN member_count = 8 THEN '8 Members'
            WHEN member_count = 9 THEN '9 Members'
            WHEN member_count = 10 THEN '10 Members'
            ELSE '11+ Members'
        END AS size_category,
        COUNT(*) AS count
    FROM (
        SELECT h.id, COUNT(r.id) as member_count
        FROM households h
        LEFT JOIN residents r ON h.id = r.household_id
        JOIN barangays b ON h.barangay_id = b.id
        WHERE b.municipality_id = $mun_id
        GROUP BY h.id
    ) AS household_sizes
    GROUP BY size_category
    ORDER BY FIELD(size_category,
        '1 Member', '2 Members', '3 Members', '4 Members', '5 Members',
        '6 Members', '7 Members', '8 Members', '9 Members', '10 Members', '11+ Members'
    )
");

$household_size_labels = [];
$household_size_data = [];
if ($household_size_result) {
    while ($row = $household_size_result->fetch_assoc()) {
        $household_size_labels[] = $row['size_category'];
        $household_size_data[] = $row['count'];
    }
} else {
    // Default values if query fails
    $household_size_labels = ['1 Member', '2 Members', '3 Members', '4 Members', '5 Members', '6 Members', '7 Members', '8 Members', '9 Members', '10 Members', '11+ Members'];
    $household_size_data = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
}

// Gender Distribution aggregated across municipality
$male_count = safeQuery($conn, "
    SELECT COUNT(*) as count 
    FROM residents r 
    JOIN barangays b ON r.barangay_id = b.id 
    WHERE b.municipality_id = $mun_id AND r.sex = 'Male'
", 0);

$female_count = safeQuery($conn, "
    SELECT COUNT(*) as count 
    FROM residents r 
    JOIN barangays b ON r.barangay_id = b.id 
    WHERE b.municipality_id = $mun_id AND r.sex = 'Female'
", 0);

// Educational Attainment aggregated across municipality
$education_result = $conn->query("
    SELECT
        CASE
            WHEN r.educational_attainment = 'N' THEN 'No Formal Education'
            WHEN r.educational_attainment IN ('K', 'ES', 'EG') THEN 'Elementary'
            WHEN r.educational_attainment IN ('HS', 'HG') THEN 'High School'
            WHEN r.educational_attainment = 'V' THEN 'Vocational'
            WHEN r.educational_attainment IN ('CU', 'CG', 'PG') THEN 'College'
            ELSE 'Other'
        END AS education_category,
        COUNT(*) AS count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id AND r.educational_attainment IS NOT NULL
    GROUP BY education_category
    ORDER BY FIELD(education_category,
        'No Formal Education', 'Elementary', 'High School', 'Vocational', 'College', 'Other'
    )
");

$education_labels = [];
$education_data = [];
if ($education_result) {
    while ($row = $education_result->fetch_assoc()) {
        $education_labels[] = $row['education_category'];
        $education_data[] = $row['count'];
    }
} else {
    $education_labels = ['No Formal Education', 'Elementary', 'High School', 'Vocational', 'College', 'Other'];
    $education_data = [0, 0, 0, 0, 0, 0];
}

// Occupation Distribution aggregated across municipality
$occupation_result = $conn->query("
    SELECT r.occupation, COUNT(*) as count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id AND r.occupation IS NOT NULL AND r.occupation != ''
    GROUP BY r.occupation
    ORDER BY count DESC
    LIMIT 10
");

$occupation_labels = [];
$occupation_data = [];
if ($occupation_result) {
    while ($row = $occupation_result->fetch_assoc()) {
        $occupation_labels[] = $row['occupation'];
        $occupation_data[] = $row['count'];
    }
} else {
    $occupation_labels = ['Farming', 'Fishing', 'Government Employee', 'Private Employee', 'Business', 'Student', 'Housewife', 'Unemployed', 'Retired', 'Others'];
    $occupation_data = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
}

// Fetch total household monthly income aggregated across municipality
$result = $conn->query("
    SELECT COALESCE(SUM(h.monthly_income), 0) AS total_income
    FROM households h
    JOIN barangays b ON h.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
");
$household_income = 0;
if ($result) {
    $household_income = $result->fetch_assoc()['total_income'] ?? 0;
}

// Fetch certificate issuance data for the last 12 months aggregated across municipality
$certificate_result = $conn->query("
    SELECT
        ci.certificate_type,
        COUNT(*) AS total,
        DATE_FORMAT(ci.issued_at, '%Y-%m') AS period
    FROM certificate_issuances ci
    INNER JOIN residents r ON ci.resident_id = r.id
    INNER JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND ci.issued_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ci.certificate_type, period
    ORDER BY period DESC
");

$certificate_data = [];
$total_certificates = 0;
$certificate_types = [];
if ($certificate_result) {
    while ($row = $certificate_result->fetch_assoc()) {
        $certificate_data[] = $row;
        $total_certificates += $row['total'];
        if (!isset($certificate_types[$row['certificate_type']])) {
            $certificate_types[$row['certificate_type']] = 0;
        }
        $certificate_types[$row['certificate_type']] += $row['total'];
    }
}

// Municipal population prediction (aggregated across all barangays)
$current_month = date('Y-m');
$municipal_population = $total_residents;
$new_residents_municipal = safeQuery($conn, "
    SELECT COUNT(*) as count 
    FROM residents r 
    JOIN barangays b ON r.barangay_id = b.id 
    WHERE b.municipality_id = $mun_id 
    AND DATE_FORMAT(r.created_at, '%Y-%m') = '$current_month'
", 0);

// Population prediction logic for municipality
$municipal_prediction = null;

// Calculate monthly growth rate
$monthly_growth_rate = ($municipal_population > 0) ? ($new_residents_municipal / $municipal_population) : 0;

// Convert to annual growth rate
$annual_growth_rate = $monthly_growth_rate * 12;

// Apply conservative bounds (2.5-4.5% for municipal level)
$adjusted_growth_rate = max($annual_growth_rate, 0.025); // Minimum 2.5%
$adjusted_growth_rate = min($adjusted_growth_rate, 0.045); // Maximum 4.5%

// Calculate projected population
$projected_population = (int)($municipal_population * (1 + $adjusted_growth_rate));
$additional_residents = $projected_population - $municipal_population;

// Get unread messages count
$unread_count = 0;
$unread_query = "
    SELECT COUNT(*) as count
    FROM messages m
    WHERE (m.recipient_id = ? OR (m.recipient_id IS NULL AND m.recipient_role = ?)) AND m.is_read = 0
";
$stmt = $conn->prepare($unread_query);
$stmt->bind_param("is", $_SESSION['user_id'], $_SESSION['role']);
if ($stmt->execute()) {
    $unread_result = $stmt->get_result();
    $unread_count = $unread_result->fetch_assoc()['count'] ?? 0;
}

// --- Vulnerable Persons Summary (with error handling) ---
$vulnerable_persons = 0;
$age_risk = 0;
$health_risk = 0;
$homeless = 0;

// Age Risk (60+ years old) - always available from residents table
$age_risk = safeQuery($conn, "
    SELECT COUNT(*) as count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) >= 60
", 0);

// Check if housing_status column exists
$column_check = $conn->query("SHOW COLUMNS FROM residents LIKE 'housing_status'");
if ($column_check && $column_check->num_rows > 0) {
    $homeless = safeQuery($conn, "
        SELECT COUNT(*) as count
        FROM residents r
        JOIN barangays b ON r.barangay_id = b.id
        WHERE b.municipality_id = $mun_id
        AND r.housing_status = 'homeless'
    ", 0);
}

// Use age_risk as primary vulnerable indicator
$vulnerable_persons = $age_risk;

// Gender & Society Distribution
$gender_society_categories = 0;
$gender_society_total = 0;

// Check if gender_identity column exists in residents table
$column_check = $conn->query("SHOW COLUMNS FROM residents LIKE 'gender_identity'");
if ($column_check && $column_check->num_rows > 0) {
    $gender_society_categories = safeQuery($conn, "
        SELECT COUNT(DISTINCT r.gender_identity) as count
        FROM residents r
        JOIN barangays b ON r.barangay_id = b.id
        WHERE b.municipality_id = $mun_id
        AND r.gender_identity IS NOT NULL
        AND r.gender_identity != ''
    ", 0);

    $gender_society_total = safeQuery($conn, "
        SELECT COUNT(*) as count
        FROM residents r
        JOIN barangays b ON r.barangay_id = b.id
        WHERE b.municipality_id = $mun_id
        AND r.gender_identity IS NOT NULL
        AND r.gender_identity != ''
    ", 0);
}

$gender_society_uncategorized = $total_residents - $gender_society_total;

$municipal_prediction = [
    "current_population" => $municipal_population,
    "new_residents_this_month" => $new_residents_municipal,
    "monthly_growth_rate" => round($monthly_growth_rate * 100, 2),
    "annual_growth_rate" => round($adjusted_growth_rate * 100, 2),
    "projected_population" => $projected_population,
    "additional_residents" => $additional_residents,
    "prediction_year" => "next_year"
];

// --- AGE BRACKET (aggregated across municipality) ---
$age_brackets = $conn->query("
    SELECT
        CASE
            WHEN TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) BETWEEN 0 AND 1 THEN 'Infant (0-1)'
            WHEN TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) BETWEEN 2 AND 4 THEN 'Toddler (2-4)'
            WHEN TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) BETWEEN 5 AND 12 THEN 'Child (5-12)'
            WHEN TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) BETWEEN 13 AND 19 THEN 'Teen (13-19)'
            WHEN TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) BETWEEN 20 AND 39 THEN 'Adult (20-39)'
            WHEN TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) BETWEEN 40 AND 59 THEN 'Middle Age Adult (40-59)'
            ELSE 'Senior Adult (60+)'
        END AS age_bracket,
        COUNT(*) AS count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    GROUP BY age_bracket
    ORDER BY FIELD(age_bracket,
        'Infant (0-1)', 'Toddler (2-4)', 'Child (5-12)', 'Teen (13-19)',
        'Adult (20-39)', 'Middle Age Adult (40-59)', 'Senior Adult (60+)'
    )
");

// Fetch the data into arrays
$age_labels = [];
$age_data = [];
if ($age_brackets && $age_brackets->num_rows > 0) {
    while ($row = $age_brackets->fetch_assoc()) {
        $age_labels[] = $row['age_bracket'];
        $age_data[] = $row['count'];
    }
} else {
    $age_labels = ['Infant (0-1)','Toddler (2-4)','Child (5-12)','Teen (13-19)','Adult (20-39)','Middle Age Adult (40-59)','Senior Adult (60+)'];
    $age_data = [0,0,0,0,0,0,0];
}

$age_labels_json = json_encode($age_labels);
$age_data_json = json_encode($age_data);

// Population per Barangay data (aggregated across municipality)
$barangay_population_result = $conn->query("
    SELECT b.name as barangay_name, COUNT(r.id) as population
    FROM barangays b
    LEFT JOIN residents r ON b.id = r.barangay_id
    WHERE b.municipality_id = $mun_id
    GROUP BY b.id, b.name
    ORDER BY population DESC
");

$barangay_names = [];
$barangay_populations = [];
if ($barangay_population_result) {
    while ($row = $barangay_population_result->fetch_assoc()) {
        $barangay_names[] = $row['barangay_name'];
        $barangay_populations[] = $row['population'];
    }
} else {
    $barangay_names = ['No Barangay Data'];
    $barangay_populations = [0];
}

// --- POPULATION DEMOGRAPHICS ---
// Senior Citizens (60+ years old)
$senior_citizens = safeQuery($conn, "
    SELECT COUNT(*) as count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) >= 60
", 0);

// Infants (0-1 years old)
$infants = safeQuery($conn, "
    SELECT COUNT(*) as count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) <= 1
", 0);

// Children (0-12 years old)
$children = safeQuery($conn, "
    SELECT COUNT(*) as count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) <= 12
", 0);

// Working age adults (18-60 years old)
$working_age = safeQuery($conn, "
    SELECT COUNT(*) as count
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE()) BETWEEN 18 AND 60
", 0);

// --- ANIMAL POPULATION ---
$animal_data = [
    'cattle' => 0,
    'carabao' => 0,
    'swine' => 0,
    'goat' => 0,
    'dog' => 0,
    'cat' => 0,
    'poultry' => 0,
    'others' => 0
];

$total_animals = 0;
$households_with_animals = 0;
$average_animals_per_household = 0;

// First check if animal_population table exists
$table_check = $conn->query("SHOW TABLES LIKE 'animal_population'");
if ($table_check && $table_check->num_rows > 0) {
    // Table exists, run the query
    $animal_result = $conn->query("
        SELECT 
            COALESCE(SUM(a.cattle), 0) as cattle,
            COALESCE(SUM(a.carabao), 0) as carabao,
            COALESCE(SUM(a.swine), 0) as swine,
            COALESCE(SUM(a.goat), 0) as goat,
            COALESCE(SUM(a.dog), 0) as dog,
            COALESCE(SUM(a.cat), 0) as cat,
            COALESCE(SUM(a.poultry), 0) as poultry,
            COALESCE(SUM(a.others), 0) as others
        FROM animal_population a
        JOIN barangays b ON a.barangay_id = b.id
        WHERE b.municipality_id = $mun_id
    ");
    
    if ($animal_result && $animal_result->num_rows > 0) {
        $animal_data = $animal_result->fetch_assoc();
        // Calculate total animals
        $total_animals = array_sum($animal_data);
    }
    
    // Households with animals
    $households_with_animals_result = $conn->query("
        SELECT COUNT(DISTINCT a.household_id) as count
        FROM animal_population a
        JOIN households h ON a.household_id = h.id
        JOIN barangays b ON h.barangay_id = b.id
        WHERE b.municipality_id = $mun_id
    ");
    if ($households_with_animals_result && $households_with_animals_result->num_rows > 0) {
        $households_with_animals = $households_with_animals_result->fetch_assoc()['count'];
    }
    
    // Average animals per household
    if ($households_with_animals > 0) {
        $average_animals_per_household = round($total_animals / $households_with_animals, 2);
    }
}

// Households without income data
$households_without_income = safeQuery($conn, "
    SELECT COUNT(*) as count
    FROM households h
    JOIN barangays b ON h.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND (h.monthly_income IS NULL OR h.monthly_income = 0)
", 0);

// Average household income
$avg_household_income_result = $conn->query("
    SELECT AVG(h.monthly_income) as avg_income
    FROM households h
    JOIN barangays b ON h.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND h.monthly_income > 0
");
$avg_household_income = 0;
if ($avg_household_income_result) {
    $avg_data = $avg_household_income_result->fetch_assoc();
    $avg_household_income = $avg_data['avg_income'] ? round($avg_data['avg_income'], 2) : 0;
}

// --- ADDITIONAL STATISTICS ---
// Average age
$avg_age = 0;
$result = $conn->query("
    SELECT AVG(TIMESTAMPDIFF(YEAR, r.birthdate, CURDATE())) as avg_age
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    WHERE b.municipality_id = $mun_id
    AND r.birthdate IS NOT NULL
");
if ($result) {
    $avg_age_data = $result->fetch_assoc();
    $avg_age = round($avg_age_data['avg_age'] ?? 0, 1);
}

// Recent activities timestamp
$recent_activities_time = date('Y-m-d H:i:s');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Municipal Dashboard - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <!-- Bootstrap CSS for grid system -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
            padding: 15px 20px;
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
        .notification-badge {
            position: absolute;
            top: 8px;
            right: 15px;
            background: #dc2626;
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 11px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        .top-bar {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            padding: 20px 30px;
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
            align-items: center;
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
        .profile-dropdown {
            position: relative;
        }
        .dropdown-menu {
            display: none;
            position: absolute;
            top: 100%;
            right: 0;
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            min-width: 120px;
            z-index: 1000;
        }
        .dropdown-menu a {
            display: block;
            padding: 10px 15px;
            color: #333;
            text-decoration: none;
            font-size: 14px;
            transition: background 0.3s ease;
        }
        .dropdown-menu a:hover {
            background: rgba(59, 130, 246, 0.1);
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
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 30px;
        }
        .card h3 {
            font-size: 18px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
        }
        .stat-item {
            text-align: center;
            padding: 20px;
            background: rgba(255, 255, 255, 0.5);
            border-radius: 15px;
            box-shadow: inset 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        .stat-item .number {
            font-size: 28px;
            font-weight: 700;
            color: #3B82F6;
            margin-bottom: 5px;
        }
        .stat-item .label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .activity-list {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        .activity-list h3 {
            font-size: 18px;
            color: #333;
            margin-bottom: 20px;
            font-weight: 600;
        }
        .activity-item {
            display: flex;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        .activity-item:last-child {
            border-bottom: none;
        }
        .activity-item i {
            margin-right: 15px;
            color: #3B82F6;
            font-size: 16px;
        }
        .activity-item .text {
            flex: 1;
        }
        .activity-item .text .title {
            font-size: 14px;
            color: #333;
            font-weight: 500;
        }
        .activity-item .text .subtitle {
            font-size: 12px;
            color: #666;
        }
        .activity-item .time {
            font-size: 12px;
            color: #999;
        }
        .chart-container {
            display: inline-block;
            margin-top: 20px;
        }
        .income-display {
            text-align: center;
            padding: 20px;
        }
        .income-label {
            font-size: 16px;
            color: #666;
            margin-bottom: 10px;
            font-weight: 500;
        }
        .income-amount {
            font-size: 28px;
            color: #3B82F6;
            font-weight: 700;
        }
        .table-container {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            overflow-x: auto;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        .table th, .table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        .table th {
            background: rgba(59, 130, 246, 0.1);
            font-weight: 600;
            color: #333;
        }
        .table tr:hover {
            background: rgba(59, 130, 246, 0.05);
        }
        .table a {
            color: #3B82F6;
            text-decoration: none;
            font-weight: 500;
        }
        .table a:hover {
            text-decoration: underline;
        }
        .btn {
            width: auto;
            padding: 0.5px 320px;
            background-color: #2563EB;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-family: 'Poppins', sans-serif;
            font-weight: 500;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        .btn:hover {
            background-color: #0284C7;
            transform: translateY(-1px);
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
        }
        /* Custom full-width class */
        .full-width-section {
            width: 100%;
            margin-bottom: 30px;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="../images/bpimrs-logo.png" alt="BPIMRS Logo">
        </div>
        <nav>
            <a href="#" class="active">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="municipality.php?id=<?php echo $_SESSION['municipality_id']; ?>">
                <i class="fas fa-city"></i>
                <span>Access Municipality</span>
            </a>
            <a href="../messages.php">
                <i class="fas fa-envelope"></i>
                <span>Messages</span>
                <?php if ($unread_count > 0): ?>
                    <span class="notification-badge"><?php echo $unread_count; ?></span>
                <?php endif; ?>
            </a>
        </nav>
    </div>
    <div class="main-content">
        <div class="top-bar">
            <div class="title">
                <h1>Municipal Dashboard</h1>
                <p><?php echo htmlspecialchars($municipality_name); ?> - Overview across all barangays</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <!-- Top row with main summary cards and sidebar -->
            <div class="row g-4">
                <!-- Left column - Main content (8 columns) -->
                <div class="col-lg-8">
                    <!-- 1. Municipal Summary - UNCHANGED -->
                    <div class="card">
                        <h3>Municipal Summary (Across All Barangays)</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($municipal_prediction['current_population']); ?></div>
                                <div class="label">Total Residents</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($total_households); ?></div>
                                <div class="label">Total Households</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo $average_household_size; ?></div>
                                <div class="label">Avg Household Size</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($municipal_prediction['new_residents_this_month']); ?></div>
                                <div class="label">New This Month</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo $municipal_prediction['annual_growth_rate']; ?>%</div>
                                <div class="label">Annual Growth</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($municipal_prediction['projected_population']); ?></div>
                                <div class="label">Projected Next Year</div>
                            </div>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            This summary aggregates data from all <?php echo $total_barangays; ?> barangays under <?php echo htmlspecialchars($municipality_name); ?>. 
                            The municipality shows a <?php echo $municipal_prediction['annual_growth_rate']; ?>% annual growth rate with 
                            <?php echo number_format($municipal_prediction['additional_residents']); ?> additional residents expected next year.
                        </p>
                    </div>
                    
                    <!-- 2. Population Overview - UNCHANGED -->
                    <div class="card">
                        <h3>Population Overview</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="number"><?php echo $municipal_prediction['monthly_growth_rate']; ?>%</div>
                                <div class="label">Monthly Rate</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($municipal_prediction['additional_residents']); ?></div>
                                <div class="label">Additional Expected</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($municipal_prediction['current_population']); ?></div>
                                <div class="label">Current Population</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($municipal_prediction['projected_population']); ?></div>
                                <div class="label">Projected Population</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo $avg_age; ?></div>
                                <div class="label">Average Age</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($total_barangays); ?></div>
                                <div class="label">Total Barangays</div>
                            </div>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Municipal population analysis shows steady growth across all barangays. 
                            The average age of residents is <?php echo $avg_age; ?> years, indicating a 
                            <?php echo $avg_age < 30 ? 'young' : ($avg_age < 40 ? 'balanced' : 'mature'); ?> demographic profile.
                        </p>
                    </div>
                </div>
                
                <!-- Right column - Sidebar content (4 columns) - UNCHANGED -->
                <div class="col-lg-4">
                    <!-- 13. Recent Activities - UNCHANGED -->
                    <div class="activity-list">
                        <h3>Recent Activities Across Municipality</h3>
                        <div class="activity-item">
                            <i class="fas fa-user-plus"></i>
                            <div class="text">
                                <div class="title">New Residents Added</div>
                                <div class="subtitle"><?php echo number_format($municipal_prediction['new_residents_this_month']); ?> new residents across all barangays in <?php echo htmlspecialchars($municipality_name); ?></div>
                            </div>
                            <div class="time">Updated</div>
                        </div>
                        <div class="activity-item">
                            <i class="fas fa-chart-line"></i>
                            <div class="text">
                                <div class="title">Municipal Report Generated</div>
                                <div class="subtitle">Monthly Summary for <?php echo htmlspecialchars($municipality_name); ?> with <?php echo $total_barangays; ?> barangays</div>
                            </div>
                            <div class="time">Today</div>
                        </div>
                        <div class="activity-item">
                            <i class="fas fa-users"></i>
                            <div class="text">
                                <div class="title">Barangay Data Updated</div>
                                <div class="subtitle">Aggregated municipal records from all <?php echo $total_barangays; ?> barangays</div>
                            </div>
                            <div class="time">Today</div>
                        </div>
                        <div class="activity-item">
                            <i class="fas fa-file-certificate"></i>
                            <div class="text">
                                <div class="title">Clearances Issued</div>
                                <div class="subtitle"><?php echo number_format($total_clearances); ?> clearances across all barangays</div>
                            </div>
                            <div class="time">This month</div>
                        </div>
                        <div class="activity-item">
                            <i class="fas fa-heartbeat"></i>
                            <div class="text">
                                <div class="title">Vulnerable Persons Monitored</div>
                                <div class="subtitle"><?php echo number_format($vulnerable_persons); ?> vulnerable individuals tracked municipality-wide</div>
                            </div>
                            <div class="time">Ongoing</div>
                        </div>
                    </div>
                    
                    <!-- 14. Quick Statistics - UNCHANGED -->
                    <div class="card">
                        <h3>Quick Statistics (Municipality-wide)</h3>
                        <div class="stats-grid" style="grid-template-columns: 1fr;">
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($male_count); ?></div>
                                <div class="label">Male Residents</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($female_count); ?></div>
                                <div class="label">Female Residents</div>
                            </div>
                            <?php if ($table_check && $table_check->num_rows > 0): ?>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($total_animals); ?></div>
                                <div class="label">Total Animals</div>
                            </div>
                            <?php endif; ?>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($gender_society_categories); ?></div>
                                <div class="label">Gender & Society Categories</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($total_households); ?></div>
                                <div class="label">Total Households</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo $municipal_prediction['annual_growth_rate']; ?>%</div>
                                <div class="label">Annual Growth Rate</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- FULL WIDTH SECTIONS BELOW (all in one 12-column row) -->
            <div class="row">
                <div class="col-12">

                    <!-- Gender & Society Distribution -->
                    <div class="card">
                        <h3>Gender & Society Distribution (Across Municipality)</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($gender_society_total); ?></div>
                                <div class="label">Total Categorized</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($gender_society_uncategorized); ?></div>
                                <div class="label">Not Categorized</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($gender_society_categories); ?></div>
                                <div class="label">Number of Categories</div>
                            </div>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            <?php if ($gender_society_categories > 0): ?>
                                Gender and society data is categorized across <?php echo $gender_society_categories; ?> distinct groups
                                municipality-wide. <?php echo number_format($gender_society_uncategorized); ?> residents await classification
                                to ensure comprehensive demographic mapping.
                            <?php else: ?>
                                Gender identity data collection is not configured. All <?php echo number_format($total_residents); ?> residents
                                require gender identity classification for complete demographic analysis.
                            <?php endif; ?>
                        </p>
                    </div>

                    <!-- Vulnerable Persons Summary -->
                    <div class="card">
                        <h3>Vulnerable Persons Summary (Across Municipality)</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($vulnerable_persons); ?></div>
                                <div class="label">Total Vulnerable</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($age_risk); ?></div>
                                <div class="label">Age Risk (60+)</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($health_risk); ?></div>
                                <div class="label">Health Risk</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($homeless); ?></div>
                                <div class="label">Homeless</div>
                            </div>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Vulnerable population monitoring focuses on age-related risks.
                            <?php echo number_format($age_risk); ?> seniors (60+) across all barangays may require special attention
                            and support services. Health risk and homeless monitoring require additional data configuration.
                        </p>
                    </div>

                    <!-- Age Distribution -->
                    <div class="card">
                        <h3>Age Distribution (Across Municipality)</h3>
                        <canvas id="ageBracketChart" style="width:100%; height:300px;"></canvas>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Age distribution aggregated from all <?php echo $total_barangays; ?> barangays shows the municipality's
                            demographic structure. The largest age group is <?php
                            if (!empty($age_labels) && !empty($age_data) && max($age_data) > 0) {
                                $max_index = array_search(max($age_data), $age_data);
                                echo $age_labels[$max_index];
                            } else {
                                echo 'Adult (20-39)';
                            }
                            ?> with <?php echo !empty($age_data) && max($age_data) > 0 ? max($age_data) : 0; ?> residents.
                        </p>
                    </div>

                    <!-- Gender Distribution -->
                    <div class="card">
                        <h3>Gender Distribution (Across Municipality)</h3>
                        <div class="chart-container">
                            <canvas id="genderChart" width="400" height="200"></canvas>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Gender distribution shows <?php echo number_format($male_count); ?> male and <?php echo number_format($female_count); ?>
                            female residents across all barangays. The gender ratio is
                            <?php echo $female_count > 0 ? round(($male_count / $female_count) * 100, 1) : 'N/A'; ?>% male to female.
                        </p>
                    </div>

                    <!-- Educational Attainment -->
                    <div class="card">
                        <h3>Educational Attainment (Across Municipality)</h3>
                        <div class="chart-container">
                            <canvas id="educationChart" width="320" height="320"></canvas>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Educational attainment aggregated across the municipality shows
                            <?php echo !empty($education_labels) && !empty($education_data) && max($education_data) > 0 ?
                            $education_labels[array_search(max($education_data), $education_data)] : 'Elementary'; ?>
                            as the most common level. <?php echo array_sum($education_data); ?> residents have recorded education data.
                        </p>
                    </div>

                    <!-- Household Income Statistics -->
                    <div class="card">
                        <h3>Household Income Statistics (Across Municipality)</h3>
                        <div class="income-display">
                            <div class="income-label">Total Household Monthly Income:</div>
                            <div class="income-amount">Php <?php echo number_format($household_income, 2); ?></div>
                        </div>
                        <div style="text-align: center; margin-top: 20px;">
                            <div style="display: inline-block; margin: 0 20px;">
                                <div style="font-size: 18px; color: #3B82F6; font-weight: 700;">Php <?php echo number_format($avg_household_income, 2); ?></div>
                                <div style="font-size: 12px; color: #666;">Average Household Income</div>
                            </div>
                            <div style="display: inline-block; margin: 0 20px;">
                                <div style="font-size: 18px; color: #DC2626; font-weight: 700;"><?php echo number_format($households_without_income); ?></div>
                                <div style="font-size: 12px; color: #666;">Households without Income Data</div>
                            </div>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Household income analysis across <?php echo $total_barangays; ?> barangays shows a total monthly income of
                            Php <?php echo number_format($household_income, 2); ?>. The average household earns Php <?php echo number_format($avg_household_income, 2); ?>
                            monthly. <?php echo number_format($households_without_income); ?> households require income data updates.
                        </p>
                    </div>

                    <!-- Household Size Distribution -->
                    <div class="card">
                        <h3>Household Size Distribution (Across Municipality)</h3>
                        <div class="chart-container">
                            <canvas id="householdSizeChart" width="400" height="200"></canvas>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Household size distribution aggregated from all barangays shows an average of
                            <?php echo $average_household_size; ?> members per household. The most common household size is
                            <?php echo !empty($household_size_labels) && !empty($household_size_data) && max($household_size_data) > 0 ?
                            $household_size_labels[array_search(max($household_size_data), $household_size_data)] :
                            '4 Members'; ?>.
                        </p>
                    </div>

                    <!-- Occupation Distribution -->
                    <div class="card">
                        <h3>Top Occupations (Across Municipality)</h3>
                        <div class="chart-container">
                            <canvas id="occupationChart" width="400" height="200"></canvas>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Occupation distribution shows the top 10 occupations across all barangays.
                            <?php echo !empty($occupation_labels) && !empty($occupation_data) && max($occupation_data) > 0 ? htmlspecialchars($occupation_labels[0]) : 'Farming'; ?> is the most
                            common occupation with <?php echo !empty($occupation_data) && max($occupation_data) > 0 ? number_format($occupation_data[0]) : '0'; ?> residents.
                        </p>
                    </div>

                    <!-- Animal Population Distribution -->
                    <?php if ($table_check && $table_check->num_rows > 0): ?>
                    <div class="card">
                        <h3>Animal Population Distribution (Across Municipality)</h3>
                        <div class="stats-grid">
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($total_animals); ?></div>
                                <div class="label">Total Animals</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($households_with_animals); ?></div>
                                <div class="label">Households with Animals</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo $average_animals_per_household; ?></div>
                                <div class="label">Avg Animals per Household</div>
                            </div>
                        </div>
                        <div class="stats-grid" style="margin-top: 15px;">
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['cattle']); ?></div>
                                <div class="label">Cattle</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['carabao']); ?></div>
                                <div class="label">Carabao</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['swine']); ?></div>
                                <div class="label">Swine</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['goat']); ?></div>
                                <div class="label">Goat</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['dog']); ?></div>
                                <div class="label">Dogs</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['cat']); ?></div>
                                <div class="label">Cats</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['poultry']); ?></div>
                                <div class="label">Poultry</div>
                            </div>
                            <div class="stat-item">
                                <div class="number"><?php echo number_format($animal_data['others']); ?></div>
                                <div class="label">Others</div>
                            </div>
                        </div>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Animal population aggregated across <?php echo $total_barangays; ?> barangays totals <?php echo number_format($total_animals); ?>
                            animals. <?php echo number_format($households_with_animals); ?> households keep animals, averaging
                            <?php echo $average_animals_per_household; ?> animals per household. <?php
                            if ($total_animals > 0) {
                                $max_animal_type = array_search(max($animal_data), $animal_data);
                                echo ucfirst($max_animal_type);
                            } else {
                                echo 'Poultry';
                            } ?> are the most common with <?php echo number_format($animal_data[$max_animal_type ?? 'poultry']); ?> animals.
                        </p>
                    </div>
                    <?php endif; ?>

                    <!-- Certificate Issuance -->
                    <div class="card">
                        <h3>Certificate Issuance (Last 12 Months - Across Municipality)</h3>
                        <div class="table-container" id="certificateTableContainer">
                            <table class="table" id="certificateTable">
                                <thead>
                                    <tr>
                                        <th>Certificate Type</th>
                                        <th>Month</th>
                                        <th>Total Issued</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($certificate_data) > 0): ?>
                                        <?php foreach ($certificate_data as $row): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($row['certificate_type']); ?></td>
                                            <td><?php echo date("F Y", strtotime($row['period'] . "-01")); ?></td>
                                            <td><?php echo number_format($row['total']); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" style="text-align: center;">No certificate data available for the last 12 months</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if (count($certificate_data) > 0): ?>
                        <p style="margin-top: 15px; color: #666; font-size: 14px; line-height: 1.5;">
                            Certificate issuance across all barangays totaled <?php echo number_format($total_certificates); ?> documents
                            over the last 12 months. <?php echo count($certificate_types); ?> different certificate types were issued,
                            with <?php echo !empty($certificate_types) ? array_search(max($certificate_types), $certificate_types) : 'Barangay Clearance'; ?>
                            being the most frequently requested.
                        </p>
                        <?php endif; ?>
                    </div>

                    <!-- Population per Barangay Chart -->
                    <div class="card">
                        <h3>Population per Barangay</h3>
                        <canvas id="barangayPopulationChart" style="width:100%; height:300px;"></canvas>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // --- Age Bracket Chart ---
        const ageCtx = document.getElementById('ageBracketChart').getContext('2d');
        new Chart(ageCtx, {
            type: 'bar',
            data: {
                labels: <?php echo $age_labels_json; ?>,
                datasets: [{
                    label: 'Number of Residents',
                    data: <?php echo $age_data_json; ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.6)',
                    borderColor: 'rgba(59, 130, 246, 1)',
                    borderWidth: 1
                }]
            },
            options: { 
                responsive: true, 
                scales: { 
                    y: { 
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Residents'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Age Bracket'
                        }
                    }
                },
                plugins: {
                    title: {
                        display: true,
                        text: 'Age Distribution Across Municipality'
                    }
                }
            }
        });

        // --- Gender Chart ---
        const genderCtx = document.getElementById('genderChart').getContext('2d');
        new Chart(genderCtx, {
            type: 'doughnut',
            data: {
                labels: ['Male', 'Female'],
                datasets: [{
                    label: 'Gender Distribution',
                    data: [<?php echo $male_count; ?>, <?php echo $female_count; ?>],
                    backgroundColor: ['rgba(59, 130, 246, 0.6)', 'rgba(252, 165, 165, 0.6)'],
                    borderColor: ['rgba(59, 130, 246, 1)', 'rgba(252, 165, 165, 1)'],
                    borderWidth: 1
                }]
            },
            options: { 
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: 'Gender Distribution Across Municipality'
                    }
                }
            }
        });

        // --- Educational Attainment Chart ---
        const eduCtx = document.getElementById('educationChart').getContext('2d');
        new Chart(eduCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($education_labels); ?>,
                datasets: [{
                    label: 'Residents',
                    data: <?php echo json_encode($education_data); ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.6)',
                    borderColor: 'rgba(59, 130, 246, 1)',
                    borderWidth: 1
                }]
            },
            options: { 
                responsive: true, 
                scales: { 
                    y: { 
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Residents'
                        }
                    }
                },
                plugins: {
                    title: {
                        display: true,
                        text: 'Educational Attainment Across Municipality'
                    }
                }
            }
        });

        // --- Household Size Distribution Chart ---
        const hhCtx = document.getElementById('householdSizeChart').getContext('2d');
        new Chart(hhCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($household_size_labels); ?>,
                datasets: [{
                    label: 'Households',
                    data: <?php echo json_encode($household_size_data); ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.6)',
                    borderColor: 'rgba(59, 130, 246, 1)',
                    borderWidth: 1
                }]
            },
            options: { 
                responsive: true, 
                scales: { 
                    y: { 
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Households'
                        }
                    }
                },
                plugins: {
                    title: {
                        display: true,
                        text: 'Household Size Distribution Across Municipality'
                    }
                }
            }
        });

        // --- Occupation Distribution Chart ---
        const occCtx = document.getElementById('occupationChart').getContext('2d');
        new Chart(occCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($occupation_labels); ?>,
                datasets: [{
                    label: 'Residents',
                    data: <?php echo json_encode($occupation_data); ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.6)',
                    borderColor: 'rgba(59, 130, 246, 1)',
                    borderWidth: 1
                }]
            },
            options: { 
                responsive: true, 
                scales: { 
                    y: { 
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Residents'
                        }
                    }
                },
                indexAxis: 'y',
                plugins: {
                    title: {
                        display: true,
                        text: 'Top Occupations Across Municipality'
                    }
                }
            }
        });

        // --- Population per Barangay Chart ---
        const barangayCtx = document.getElementById('barangayPopulationChart').getContext('2d');
        new Chart(barangayCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($barangay_names); ?>,
                datasets: [{
                    label: 'Population',
                    data: <?php echo json_encode($barangay_populations); ?>,
                    backgroundColor: 'rgba(59, 130, 246, 0.6)',
                    borderColor: 'rgba(59, 130, 246, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Population'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Barangay'
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    title: {
                        display: true,
                        text: 'Population Distribution Across Barangays'
                    }
                }
            }
        });
    });
    </script>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>