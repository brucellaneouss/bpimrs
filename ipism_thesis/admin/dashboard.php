<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

// PROVINCE-WIDE AGGREGATION QUERIES

// Get total residents per municipality
$municipality_residents = $conn->query("
    SELECT m.name as municipality_name, COUNT(r.id) as resident_count
    FROM municipalities m
    LEFT JOIN barangays b ON m.id = b.municipality_id
    LEFT JOIN residents r ON b.id = r.barangay_id
    GROUP BY m.id, m.name
    ORDER BY m.name
");

// Get total residents per barangay
$barangay_residents = $conn->query("
    SELECT b.name as barangay_name, m.name as municipality_name, COUNT(r.id) as resident_count
    FROM barangays b
    JOIN municipalities m ON b.municipality_id = m.id
    LEFT JOIN residents r ON b.id = r.barangay_id
    GROUP BY b.id, b.name, m.name
    ORDER BY m.name, b.name
");

// Get total users per role
$user_stats = $conn->query("
    SELECT role, COUNT(*) as count
    FROM users
    GROUP BY role
    ORDER BY role
");

// PROVINCE-WIDE POPULATION STATISTICS
$current_month = date('Y-m');
$result = $conn->query("SELECT COUNT(*) as count FROM residents");
$row = $result->fetch_assoc();
$province_population = $row['count'];

$result = $conn->query("SELECT COUNT(*) as count FROM residents WHERE DATE_FORMAT(created_at, '%Y-%m') = '$current_month'");
$row = $result->fetch_assoc();
$new_residents_province = $row['count'];

// Get monthly resident additions for the past 12 months across province
$monthly_data = [];
for ($i = 11; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $result = $conn->query("SELECT COUNT(*) as count FROM residents WHERE DATE_FORMAT(created_at, '%Y-%m') = '$month'");
    $row = $result->fetch_assoc();
    $count = $row['count'];
    $monthly_data[] = [
        'month' => $month,
        'count' => $count
    ];
}

// Province-wide population prediction logic
$province_prediction = null;
$monthly_growth_rate = ($province_population > 0) ? ($new_residents_province / $province_population) : 0;
$annual_growth_rate = $monthly_growth_rate * 12;
$adjusted_growth_rate = max($annual_growth_rate, 0.02);
$adjusted_growth_rate = min($adjusted_growth_rate, 0.04);
$projected_population = (int)($province_population * (1 + $adjusted_growth_rate));
$additional_residents = $projected_population - $province_population;

$province_prediction = [
    "current_population" => $province_population,
    "new_residents_this_month" => $new_residents_province,
    "monthly_growth_rate" => round($monthly_growth_rate * 100, 2),
    "annual_growth_rate" => round($adjusted_growth_rate * 100, 2),
    "projected_population" => $projected_population,
    "additional_residents" => $additional_residents,
    "prediction_year" => "next_year",
    "monthly_data" => $monthly_data
];

// Age Bracket Distribution for province-wide
$age_brackets = $conn->query("
    SELECT
        CASE
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 0 AND 1 THEN 'Infant (0-1)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 2 AND 4 THEN 'Toddler (2-4)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 5 AND 12 THEN 'Child (5-12)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 13 AND 19 THEN 'Teen (13-19)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 20 AND 39 THEN 'Adult (20-39)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 40 AND 59 THEN 'Middle Age Adult (40-59)'
            ELSE 'Senior Adult (60+)'
        END as age_bracket, 
        COUNT(*) as count
    FROM residents
    GROUP BY age_bracket
    ORDER BY FIELD(age_bracket, 'Infant (0-1)', 'Toddler (2-4)', 'Child (5-12)', 'Teen (13-19)', 
              'Adult (20-39)', 'Middle Age Adult (40-59)', 'Senior Adult (60+)')
");

$age_labels = [];
$age_data = [];
if ($age_brackets) {
    while ($row = $age_brackets->fetch_assoc()) {
        $age_labels[] = $row['age_bracket'];
        $age_data[] = $row['count'];
    }
}
$age_labels_json = json_encode($age_labels);
$age_data_json = json_encode($age_data);

// Total households province-wide
$total_households_province = $conn->query("SELECT COUNT(*) as count FROM households")->fetch_assoc()['count'];

// Average household size for province
$avg_household_size_province = $total_households_province > 0 ? round($province_prediction['current_population'] / $total_households_province, 2) : 0;

// Average household size per municipality across province
$avg_household_size_per_mun = $conn->query("
    SELECT m.name as municipality_name, COUNT(r.id) as population, ROUND(AVG(hh_size), 2) as avg_size
    FROM municipalities m
    LEFT JOIN barangays b ON m.id = b.municipality_id
    LEFT JOIN residents r ON b.id = r.barangay_id
    LEFT JOIN (
        SELECT h.barangay_id, COUNT(r2.id) as hh_size
        FROM households h
        LEFT JOIN residents r2 ON h.id = r2.household_id
        GROUP BY h.id
    ) hh ON b.id = hh.barangay_id
    GROUP BY m.id, m.name
    ORDER BY m.name
");

// Household size distribution province-wide
$household_size_dist = $conn->query("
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
        GROUP BY h.id
    ) AS household_sizes
    GROUP BY size_category
    ORDER BY FIELD(size_category,
        '1 Member', '2 Members', '3 Members', '4 Members', '5 Members',
        '6 Members', '7 Members', '8 Members', '9 Members', '10 Members', '11+ Members'
    )
");

$hh_size_labels = [];
$hh_size_data = [];
while ($row = $household_size_dist->fetch_assoc()) {
    $hh_size_labels[] = $row['size_category'];
    $hh_size_data[] = $row['count'];
}

// Gender Distribution province-wide
$male_count_province = $conn->query("SELECT COUNT(*) as count FROM residents WHERE sex = 'Male'")->fetch_assoc()['count'];
$female_count_province = $conn->query("SELECT COUNT(*) as count FROM residents WHERE sex = 'Female'")->fetch_assoc()['count'];

// Educational Attainment province-wide
$education_result_province = $conn->query("
    SELECT
        CASE
            WHEN educational_attainment = 'N' THEN 'No Formal Education'
            WHEN educational_attainment IN ('K', 'ES', 'EG') THEN 'Elementary'
            WHEN educational_attainment IN ('HS', 'HG') THEN 'High School'
            WHEN educational_attainment = 'V' THEN 'Vocational'
            WHEN educational_attainment IN ('CU', 'CG', 'PG') THEN 'College'
            ELSE 'Other'
        END AS education_category,
        COUNT(*) AS count
    FROM residents
    WHERE educational_attainment IS NOT NULL AND educational_attainment != ''
    GROUP BY education_category
    ORDER BY FIELD(education_category,
        'No Formal Education', 'Elementary', 'High School', 'Vocational', 'College', 'Other'
    )
");

$education_labels_province = [];
$education_data_province = [];
while ($row = $education_result_province->fetch_assoc()) {
    $education_labels_province[] = $row['education_category'];
    $education_data_province[] = $row['count'];
}

// Occupation Distribution province-wide (Top 10)
$occupation_result_province = $conn->query("
    SELECT occupation, COUNT(*) as count
    FROM residents
    WHERE occupation IS NOT NULL AND occupation != ''
    GROUP BY occupation
    ORDER BY count DESC
    LIMIT 10
");

$occupation_labels_province = [];
$occupation_data_province = [];
while ($row = $occupation_result_province->fetch_assoc()) {
    $occupation_labels_province[] = $row['occupation'];
    $occupation_data_province[] = $row['count'];
}

// Total household income province-wide
$household_income_province = $conn->query("SELECT COALESCE(SUM(monthly_income), 0) AS total_income FROM households")->fetch_assoc()['total_income'];
$avg_household_income_province = $total_households_province > 0 ? round($household_income_province / $total_households_province, 2) : 0;
$households_no_income = $conn->query("SELECT COUNT(*) as count FROM households WHERE monthly_income IS NULL OR monthly_income = 0")->fetch_assoc()['count'];

// Population per Municipality across province
$mun_population = $conn->query("
    SELECT m.name as municipality_name, COUNT(r.id) as population
    FROM municipalities m
    LEFT JOIN barangays b ON m.id = b.municipality_id
    LEFT JOIN residents r ON b.id = r.barangay_id
    GROUP BY m.id, m.name
    ORDER BY population DESC
");

$mun_names = [];
$mun_populations = [];
while ($row = $mun_population->fetch_assoc()) {
    $mun_names[] = $row['municipality_name'];
    $mun_populations[] = $row['population'];
}

// Population per Barangay across province (top 20)
$barangay_population_province = $conn->query("
    SELECT b.name as barangay_name, m.name as municipality_name, COUNT(r.id) as population
    FROM barangays b
    JOIN municipalities m ON b.municipality_id = m.id
    LEFT JOIN residents r ON b.id = r.barangay_id
    GROUP BY b.id, b.name, m.name
    ORDER BY population DESC
    LIMIT 20
");

$barangay_names_province = [];
$barangay_populations_province = [];
while ($row = $barangay_population_province->fetch_assoc()) {
    $barangay_names_province[] = $row['barangay_name'] . ' (' . $row['municipality_name'] . ')';
    $barangay_populations_province[] = $row['population'];
}

// Certificate issuance province-wide last 12 months
$certificate_data_province = $conn->query("
    SELECT
        ci.certificate_type,
        m.name as municipality_name,
        b.name as barangay_name,
        COUNT(*) AS total,
        DATE_FORMAT(ci.issued_at, '%Y-%m') AS period
    FROM certificate_issuances ci
    INNER JOIN residents r ON ci.resident_id = r.id
    INNER JOIN barangays b ON r.barangay_id = b.id
    INNER JOIN municipalities m ON b.municipality_id = m.id
    WHERE ci.issued_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ci.certificate_type, m.id, m.name, b.id, b.name, period
    ORDER BY period DESC, m.name, b.name
");

// NEW PROVINCE-WIDE SECTIONS

// 1. Gender and Society Distribution (Province-wide)
$gender_society_province = [
    'total_categorized' => 0,
    'not_categorized' => $province_population,
    'num_categories' => 0
];

// Check if gender_society column exists
try {
    $result = $conn->query("SHOW COLUMNS FROM residents LIKE 'gender_society'");
    if ($result->num_rows > 0) {
        // Column exists, get province-wide statistics
        $gs_result = $conn->query("
            SELECT 
                COUNT(*) as total_categorized,
                SUM(CASE WHEN gender_society IS NULL OR gender_society = '' THEN 1 ELSE 0 END) as not_categorized,
                COUNT(DISTINCT gender_society) as num_categories
            FROM residents
        ");
        if ($gs_result) {
            $row = $gs_result->fetch_assoc();
            $gender_society_province = [
                'total_categorized' => $row['total_categorized'] ?? 0,
                'not_categorized' => $row['not_categorized'] ?? $province_population,
                'num_categories' => $row['num_categories'] ?? 0
            ];
        }
    }
} catch (Exception $e) {
    // Column doesn't exist, use default values
}

// 2. Vulnerable Persons Summary (Province-wide)
$vulnerable_summary_province = [
    'total_vulnerable' => 0,
    'age_risk' => 0,
    'health_risk' => 0,
    'homeless' => 0,
    'economic_risk' => 0
];

// Get vulnerable persons data from residents table province-wide
try {
    $result = $conn->query("
        SELECT 
            COUNT(*) as total_vulnerable,
            SUM(CASE WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60 OR TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) < 5 THEN 1 ELSE 0 END) as age_risk,
            SUM(CASE WHEN disability != '' AND disability IS NOT NULL THEN 1 ELSE 0 END) as health_risk,
            SUM(CASE WHEN housing_status = 'Homeless' THEN 1 ELSE 0 END) as homeless,
            SUM(CASE WHEN monthly_income < 10000 THEN 1 ELSE 0 END) as economic_risk
        FROM residents r
        LEFT JOIN households h ON r.household_id = h.id
        WHERE TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60 
           OR TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) < 5
           OR (disability != '' AND disability IS NOT NULL)
           OR housing_status = 'Homeless'
           OR h.monthly_income < 10000
    ");
    if ($result) {
        $row = $result->fetch_assoc();
        $vulnerable_summary_province = [
            'total_vulnerable' => $row['total_vulnerable'] ?? 0,
            'age_risk' => $row['age_risk'] ?? 0,
            'health_risk' => $row['health_risk'] ?? 0,
            'homeless' => $row['homeless'] ?? 0,
            'economic_risk' => $row['economic_risk'] ?? 0
        ];
    }
} catch (Exception $e) {
    // Fallback to basic senior count
    $vulnerable_summary_province['total_vulnerable'] = $conn->query("SELECT COUNT(*) as count FROM residents WHERE TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60")->fetch_assoc()['count'] ?? 0;
}

// 3. Animal Population Distribution (Province-wide)
$animal_stats_province = [
    'total_animals' => 0,
    'households_with_animals' => 0,
    'avg_animals_per_household' => 0
];

$animal_type_labels_province = [];
$animal_type_data_province = [];

try {
    $result = $conn->query("SELECT 1 FROM animals LIMIT 1");
    if ($result) {
        // Animals table exists - get province-wide stats
        $animal_stats_result = $conn->query("
            SELECT 
                COUNT(*) as total_animals,
                COUNT(DISTINCT household_id) as households_with_animals,
                AVG(animal_count) as avg_animals_per_household
            FROM (
                SELECT household_id, COUNT(*) as animal_count
                FROM animals
                GROUP BY household_id
            ) as household_animals
        ");
        if ($animal_stats_result) {
            $row = $animal_stats_result->fetch_assoc();
            $animal_stats_province = [
                'total_animals' => $row['total_animals'] ?? 0,
                'households_with_animals' => $row['households_with_animals'] ?? 0,
                'avg_animals_per_household' => $row['avg_animals_per_household'] ?? 0
            ];
        }
        
        // Get animal types distribution across province
        $animal_types = $conn->query("
            SELECT animal_type, COUNT(*) as count
            FROM animals
            GROUP BY animal_type
            ORDER BY count DESC
            LIMIT 10
        ");
        
        while ($row = $animal_types->fetch_assoc()) {
            $animal_type_labels_province[] = $row['animal_type'];
            $animal_type_data_province[] = $row['count'];
        }
    }
} catch (Exception $e) {
    // Animals table doesn't exist, use empty values
}

// 4. Sector summaries province-wide
$seniors_count_province = $conn->query("SELECT COUNT(*) as count FROM residents WHERE TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60")->fetch_assoc()['count'];
$minors_count_province = $conn->query("SELECT COUNT(*) as count FROM residents WHERE TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) < 18")->fetch_assoc()['count'];
$pwd_households_count_province = $conn->query("SELECT COUNT(*) as count FROM households WHERE pwd_household_member = 'Yes'")->fetch_assoc()['count'];

// 5. Get average household income per municipality
$avg_income_per_mun = $conn->query("
    SELECT m.name as municipality_name, 
           COUNT(DISTINCT h.id) as household_count,
           COALESCE(AVG(h.monthly_income), 0) as avg_income,
           COALESCE(SUM(h.monthly_income), 0) as total_income
    FROM municipalities m
    LEFT JOIN barangays b ON m.id = b.municipality_id
    LEFT JOIN households h ON b.id = h.barangay_id
    GROUP BY m.id, m.name
    ORDER BY avg_income DESC
");

// 6. Get educational attainment per municipality
$education_per_mun = $conn->query("
    SELECT m.name as municipality_name,
           SUM(CASE WHEN r.educational_attainment IN ('CU', 'CG', 'PG') THEN 1 ELSE 0 END) as college,
           SUM(CASE WHEN r.educational_attainment IN ('HS', 'HG') THEN 1 ELSE 0 END) as high_school,
           SUM(CASE WHEN r.educational_attainment IN ('K', 'ES', 'EG') THEN 1 ELSE 0 END) as elementary,
           SUM(CASE WHEN r.educational_attainment = 'N' THEN 1 ELSE 0 END) as no_formal_education,
           COUNT(r.id) as total_residents
    FROM municipalities m
    LEFT JOIN barangays b ON m.id = b.municipality_id
    LEFT JOIN residents r ON b.id = r.barangay_id
    WHERE r.educational_attainment IS NOT NULL AND r.educational_attainment != ''
    GROUP BY m.id, m.name
    ORDER BY total_residents DESC
");

// Get unread messages count
$unread_count = 0;
$unread_query = "
    SELECT COUNT(*) as count
    FROM messages m
    WHERE (m.recipient_id = ? OR (m.recipient_id IS NULL AND m.recipient_role = ?)) AND m.is_read = 0
";
$stmt = $conn->prepare($unread_query);
$stmt->bind_param("is", $_SESSION['user_id'], $_SESSION['role']);
$stmt->execute();
$unread_result = $stmt->get_result();
$unread_count = $unread_result->fetch_assoc()['count'];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Add Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            margin-top: 20px;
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
        .description {
            color: #666;
            font-size: 14px;
            margin-top: 10px;
            line-height: 1.5;
            padding: 10px;
            background: rgba(59, 130, 246, 0.05);
            border-radius: 8px;
            border-left: 3px solid #3B82F6;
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
            <a href="manage_users.php">
                <i class="fas fa-users"></i>
                <span>Users</span>
            </a>
            <a href="manage_municipalities.php">
                <i class="fas fa-city"></i>
                <span>Add Municipality and Barangay</span>
            </a>
            <a href="view_barangay_data.php">
                <i class="fas fa-home"></i>
                <span>View Barangays and Municipalities</span>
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
                <h1>Biliran Provincial Information Management and Reporting System</h1>
                <p>Province-wide Dashboard Overview - Aggregated across all <?php echo number_format(count($mun_names)); ?> municipalities and all barangays in the province</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <!-- Bootstrap Grid System - UPDATED LAYOUT -->
            <div class="container-fluid">
                <!-- First Row: Provincial Summary and Population Overview with Side Cards -->
                <div class="row">
                    <!-- Main Content Area - 8 columns -->
                    <div class="col-lg-8 col-md-12">

                        <!-- Provincial Summary -->
                        <div class="card">
                            <h3>Provincial Summary (Across All Municipalities)</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($province_prediction['current_population']); ?></div>
                                    <div class="label">Total Residents</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_households_province); ?></div>
                                    <div class="label">Total Households</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo $avg_household_size_province; ?></div>
                                    <div class="label">Avg Household Size</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($province_prediction['new_residents_this_month']); ?></div>
                                    <div class="label">New This Month</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo $province_prediction['annual_growth_rate']; ?>%</div>
                                    <div class="label">Annual Growth</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($province_prediction['projected_population']); ?></div>
                                    <div class="label">Projected Next Year</div>
                                </div>
                            </div>
                            <div class="description">
                                <strong>Province-wide Aggregation:</strong> Data aggregated from all <?php echo number_format(count($mun_names)); ?> municipalities and all barangays across the entire province. This represents the complete provincial population and household statistics.
                            </div>
                        </div>

                        <!-- Population Overview -->
                        <div class="card">
                            <h3>Population Overview (Across Province)</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo $province_prediction['monthly_growth_rate']; ?>%</div>
                                    <div class="label">Monthly Growth Rate</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($province_prediction['additional_residents']); ?></div>
                                    <div class="label">Additional Expected</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($province_prediction['current_population']); ?></div>
                                    <div class="label">Current Population</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($province_prediction['projected_population']); ?></div>
                                    <div class="label">Projected Next Year</div>
                                </div>
                            </div>
                            <div class="description">
                                <strong>Statistical Summary:</strong> Province-wide population analysis showing growth trends across all municipalities. Based on <?php echo number_format($province_prediction['current_population']); ?> current residents with <?php echo $province_prediction['annual_growth_rate']; ?>% annual growth rate.
                            </div>
                        </div>

                    </div>

                    <!-- Side Panels Area - 4 columns -->
                    <div class="col-lg-4 col-md-12">
                        <!-- Recent Province-wide Activities -->
                        <div class="activity-list">
                            <h3>Recent Province-wide Activities</h3>
                            <div class="activity-item">
                                <i class="fas fa-user-plus"></i>
                                <div class="text">
                                    <div class="title">New Residents Added</div>
                                    <div class="subtitle"><?php echo number_format($province_prediction['new_residents_this_month']); ?> new residents across all municipalities</div>
                                </div>
                                <div class="time">Updated</div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-home"></i>
                                <div class="text">
                                    <div class="title">Households Registered</div>
                                    <div class="subtitle"><?php echo number_format($total_households_province); ?> total households province-wide</div>
                                </div>
                                <div class="time">Current</div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-chart-line"></i>
                                <div class="text">
                                    <div class="title">Provincial Report Generated</div>
                                    <div class="subtitle">Monthly Summary for all <?php echo count($mun_names); ?> municipalities</div>
                                </div>
                                <div class="time">Today</div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-heartbeat"></i>
                                <div class="text">
                                    <div class="title">Vulnerable Persons Monitored</div>
                                    <div class="subtitle"><?php echo number_format($vulnerable_summary_province['total_vulnerable']); ?> vulnerable individuals tracked</div>
                                </div>
                                <div class="time">Ongoing</div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-graduation-cap"></i>
                                <div class="text">
                                    <div class="title">Education Data Updated</div>
                                    <div class="subtitle"><?php echo number_format(array_sum($education_data_province)); ?> residents with education data</div>
                                </div>
                                <div class="time">Current</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Second Row: FULL-WIDTH CHARTS AND CARDS -->
                <div class="row">
                    <div class="col-12">

                        <!-- Age Distribution -->
                        <div class="card">
                            <h3>Age Distribution (Across Province)</h3>
                            <canvas id="ageBracketChart" style="width:100%; height:300px;"></canvas>
                            <div class="description">
                                <strong>Province-wide Age Analysis:</strong> Age distribution across all <?php echo number_format($province_population); ?> residents in the province. Shows demographic patterns from infants to senior adults.
                            </div>
                        </div>

                        <!-- Gender Distribution -->
                        <div class="card">
                            <h3>Gender Distribution (Across Province)</h3>
                            <div class="chart-container">
                                <canvas id="genderChart" width="320" height="320"></canvas>
                            </div>
                            <div class="description">
                                <strong>Province-wide Gender Analysis:</strong> Gender distribution across all residents. Total male residents: <?php echo number_format($male_count_province); ?>, total female residents: <?php echo number_format($female_count_province); ?>.
                            </div>
                        </div>

                        <!-- Educational Attainment -->
                        <div class="card">
                            <h3>Educational Attainment (Across Province)</h3>
                            <div class="chart-container">
                                <canvas id="educationChart" width="320" height="320"></canvas>
                            </div>
                            <div class="description">
                                <strong>Province-wide Education Analysis:</strong> Educational attainment levels across all residents in the province. Aggregated from all municipalities and barangays.
                            </div>
                        </div>

                        <!-- Household Size Distribution -->
                        <div class="card">
                            <h3>Household Size Distribution (Across Province)</h3>
                            <div class="chart-container">
                                <canvas id="householdSizeChart" width="400" height="200"></canvas>
                            </div>
                            <div class="description">
                                <strong>Province-wide Household Analysis:</strong> Distribution of household sizes across all <?php echo number_format($total_households_province); ?> households in the province. Average household size: <?php echo $avg_household_size_province; ?> members.
                            </div>
                        </div>

                        <!-- Occupation Distribution -->
                        <div class="card">
                            <h3>Top Occupations (Across Province)</h3>
                            <div class="chart-container">
                                <canvas id="occupationChart" width="400" height="200"></canvas>
                            </div>
                            <div class="description">
                                <strong>Province-wide Occupation Analysis:</strong> Top 10 occupations across all residents in the province. Aggregated from all municipalities and barangays.
                            </div>
                        </div>

                        <!-- Vulnerable Persons Summary -->
                        <div class="card">
                            <h3>Vulnerable Persons Summary (Across Province)</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($vulnerable_summary_province['total_vulnerable']); ?></div>
                                    <div class="label">Total Vulnerable</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($vulnerable_summary_province['age_risk']); ?></div>
                                    <div class="label">Age Risk</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($vulnerable_summary_province['health_risk']); ?></div>
                                    <div class="label">Health Risk</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($vulnerable_summary_province['homeless']); ?></div>
                                    <div class="label">Homeless</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($vulnerable_summary_province['economic_risk']); ?></div>
                                    <div class="label">Economic Risk</div>
                                </div>
                            </div>
                            <div class="description">
                                <strong>Province-wide Vulnerability:</strong> Total vulnerable persons identified across all municipalities, including age-based risks (seniors 60+ and children under 5), health disabilities, homelessness, and economic vulnerabilities.
                            </div>
                        </div>

                        <!-- Gender and Society Distribution -->
                        <?php if ($gender_society_province['num_categories'] > 0): ?>
                        <div class="card">
                            <h3>Gender and Society Distribution (Across Province)</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($gender_society_province['total_categorized']); ?></div>
                                    <div class="label">Total Categorized</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($gender_society_province['not_categorized']); ?></div>
                                    <div class="label">Not Categorized</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($gender_society_province['num_categories']); ?></div>
                                    <div class="label">Number of Categories</div>
                                </div>
                            </div>
                            <div class="description">
                                <strong>Province-wide Gender Society Analysis:</strong> Shows gender and society distribution across the entire province with <?php echo $gender_society_province['num_categories']; ?> distinct categories identified.
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Household Income Statistics -->
                        <div class="card">
                            <h3>Household Income Statistics (Across Province)</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number">Php <?php echo number_format($household_income_province, 2); ?></div>
                                    <div class="label">Total Monthly Income</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number">Php <?php echo number_format($avg_household_income_province, 2); ?></div>
                                    <div class="label">Average Household Income</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($households_no_income); ?></div>
                                    <div class="label">Households No Income Data</div>
                                </div>
                            </div>
                            <div class="description">
                                <strong>Province-wide Income Analysis:</strong> Total household monthly income aggregated across all <?php echo number_format($total_households_province); ?> households in the province. Average household income: Php <?php echo number_format($avg_household_income_province, 2); ?>.
                            </div>
                        </div>

                        <!-- Animal Population Distribution -->
                        <?php if (!empty($animal_type_labels_province)): ?>
                        <div class="card">
                            <h3>Animal Population Distribution (Across Province)</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($animal_stats_province['total_animals']); ?></div>
                                    <div class="label">Total Animals</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($animal_stats_province['households_with_animals']); ?></div>
                                    <div class="label">Households with Animals</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo round($animal_stats_province['avg_animals_per_household'], 2); ?></div>
                                    <div class="label">Avg Animals per Household</div>
                                </div>
                            </div>
                            <div class="chart-container">
                                <canvas id="animalTypeChart" width="400" height="200"></canvas>
                            </div>
                            <div class="description">
                                <strong>Province-wide Animal Analysis:</strong> Animal population distribution across the entire province. <?php echo number_format($animal_stats_province['households_with_animals']); ?> households have animals, with an average of <?php echo round($animal_stats_province['avg_animals_per_household'], 2); ?> animals per household.
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Population per Municipality -->
                        <div class="card">
                            <h3>Population per Municipality</h3>
                            <canvas id="municipalityPopulationChart" style="width:100%; height:300px;"></canvas>
                            <div class="description">
                                <strong>Province-wide Municipality Analysis:</strong> Population distribution across all <?php echo number_format(count($mun_names)); ?> municipalities in the province. Shows relative population sizes and distribution patterns.
                            </div>
                        </div>

                        <!-- Population per Barangay (Top 20) -->
                        <div class="card">
                            <h3>Population per Barangay (Top 20)</h3>
                            <canvas id="barangayPopulationChart" style="width:100%; height:300px;"></canvas>
                            <div class="description">
                                <strong>Province-wide Barangay Analysis:</strong> Top 20 most populated barangays across all municipalities in the province. Represents the most densely populated areas in the province.
                            </div>
                        </div>

                        <!-- Certificate Issuance -->
                        <div class="card">
                            <h3>Certificate Issuance (Last 12 Months - Across Province)</h3>
                            <div class="table-container">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Certificate Type</th>
                                            <th>Municipality</th>
                                            <th>Barangay</th>
                                            <th>Month</th>
                                            <th>Total Issued</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($certificate_data_province->num_rows > 0): ?>
                                            <?php while ($row = $certificate_data_province->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($row['certificate_type']); ?></td>
                                                <td><?php echo htmlspecialchars($row['municipality_name']); ?></td>
                                                <td><?php echo htmlspecialchars($row['barangay_name']); ?></td>
                                                <td><?php echo date("F Y", strtotime($row['period'] . "-01")); ?></td>
                                                <td><?php echo number_format($row['total']); ?></td>
                                            </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" style="text-align: center;">No certificate issuances recorded in the last 12 months across the province</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <div class="description">
                                <strong>Province-wide Certificate Analysis:</strong> Certificate issuance records aggregated from all municipalities and barangays across the province for the last 12 months.
                            </div>
                        </div>

                        <!-- Additional Province-wide Statistics -->
                        <div class="card">
                            <h3>Additional Province-wide Statistics</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($seniors_count_province); ?></div>
                                    <div class="label">Seniors (60+)</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($minors_count_province); ?></div>
                                    <div class="label">Minors (<18)</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($pwd_households_count_province); ?></div>
                                    <div class="label">PWD Households</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format(count($mun_names)); ?></div>
                                    <div class="label">Total Municipalities</div>
                                </div>
                            </div>
                            <div class="description">
                                <strong>Province-wide Sector Analysis:</strong> Additional demographic statistics aggregated across the entire province, including senior citizens, minors, and households with persons with disabilities.
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // --- Age Bracket Chart ---
        const ctx = document.getElementById('ageBracketChart').getContext('2d');
        new Chart(ctx, {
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
                        text: 'Province-wide Age Distribution'
                    }
                }
            }
        });

        // --- Gender Distribution Chart ---
        const genderCtx = document.getElementById('genderChart').getContext('2d');
        new Chart(genderCtx, {
            type: 'doughnut',
            data: {
                labels: ['Male', 'Female'],
                datasets: [{
                    label: 'Gender Distribution',
                    data: [<?php echo $male_count_province; ?>, <?php echo $female_count_province; ?>],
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
                        text: 'Province-wide Gender Distribution'
                    }
                }
            }
        });

        // --- Educational Attainment Chart ---
        const eduCtx = document.getElementById('educationChart').getContext('2d');
        new Chart(eduCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($education_labels_province); ?>,
                datasets: [{
                    label: 'Residents',
                    data: <?php echo json_encode($education_data_province); ?>,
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
                        text: 'Province-wide Educational Attainment'
                    }
                }
            }
        });

        // --- Household Size Distribution Chart ---
        const hhCtx = document.getElementById('householdSizeChart').getContext('2d');
        new Chart(hhCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($hh_size_labels); ?>,
                datasets: [{
                    label: 'Households',
                    data: <?php echo json_encode($hh_size_data); ?>,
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
                        text: 'Province-wide Household Size Distribution'
                    }
                }
            }
        });

        // --- Occupation Distribution Chart ---
        const occCtx = document.getElementById('occupationChart').getContext('2d');
        new Chart(occCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($occupation_labels_province); ?>,
                datasets: [{
                    label: 'Residents',
                    data: <?php echo json_encode($occupation_data_province); ?>,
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
                        text: 'Province-wide Occupation Distribution (Top 10)'
                    }
                }
            }
        });

        // --- Animal Type Distribution Chart ---
        <?php if (!empty($animal_type_labels_province)): ?>
        const animalCtx = document.getElementById('animalTypeChart').getContext('2d');
        new Chart(animalCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($animal_type_labels_province); ?>,
                datasets: [{
                    label: 'Number of Animals',
                    data: <?php echo json_encode($animal_type_data_province); ?>,
                    backgroundColor: 'rgba(34, 197, 94, 0.6)',
                    borderColor: 'rgba(34, 197, 94, 1)',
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
                            text: 'Number of Animals'
                        }
                    }
                },
                indexAxis: 'y',
                plugins: {
                    title: {
                        display: true,
                        text: 'Province-wide Animal Type Distribution'
                    }
                }
            }
        });
        <?php endif; ?>

        // --- Population per Municipality Chart ---
        const munCtx = document.getElementById('municipalityPopulationChart').getContext('2d');
        new Chart(munCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($mun_names); ?>,
                datasets: [{
                    label: 'Population',
                    data: <?php echo json_encode($mun_populations); ?>,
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
                        },
                        ticks: {
                            stepSize: 1
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Municipality'
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    title: {
                        display: true,
                        text: 'Province-wide Population per Municipality'
                    }
                }
            }
        });

        // --- Population per Barangay Chart (Top 20) ---
        const barangayCtx = document.getElementById('barangayPopulationChart').getContext('2d');
        new Chart(barangayCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($barangay_names_province); ?>,
                datasets: [{
                    label: 'Population',
                    data: <?php echo json_encode($barangay_populations_province); ?>,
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
                        },
                        ticks: {
                            stepSize: 1
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'Barangay'
                        },
                        ticks: {
                            callback: function(value, index, values) {
                                // Truncate long labels for better display
                                const label = this.getLabelForValue(value);
                                return label.length > 20 ? label.substring(0, 20) + '...' : label;
                            }
                        }
                    }
                },
                plugins: {
                    legend: {
                        display: false
                    },
                    title: {
                        display: true,
                        text: 'Province-wide Population per Barangay (Top 20)'
                    }
                }
            }
        });
    });
    </script>
</body>
</html>