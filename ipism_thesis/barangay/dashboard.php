<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'barangay') {
    header('Location: ../login.php');
    exit;
}

$barangay_id = $_GET['barangay_id'] ?? $_SESSION['barangay_id'] ?? null;
if (!$barangay_id) {
    header('Location: ../login.php');
    exit;
}

require_once '../includes/config.php';
$conn = getDBConnection();

// Get barangay name
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$barangay_info = $stmt->get_result()->fetch_assoc();
$barangay_name = $barangay_info['barangay_name'] ?? 'Unknown';
$municipality_name = $barangay_info['municipality_name'] ?? 'Unknown';

// Get current date values
$current_month = date('Y-m');
$current_year = date('Y');

// ====================== RESIDENT STATISTICS ======================

// Total Residents
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM residents WHERE barangay_id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$total_residents = $stmt->get_result()->fetch_assoc()['count'] ?? 0;

// New residents this month
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM residents WHERE barangay_id = ? AND DATE_FORMAT(created_at, '%Y-%m') = ?");
$stmt->bind_param("is", $barangay_id, $current_month);
$stmt->execute();
$new_residents_this_month = $stmt->get_result()->fetch_assoc()['count'] ?? 0;

// Growth calculation based on last 12 months
$stmt = $conn->prepare("
    SELECT 
        (SELECT COUNT(*) FROM residents WHERE barangay_id = ? AND created_at < DATE_SUB(NOW(), INTERVAL 12 MONTH)) as residents_12_months_ago,
        COUNT(*) as current_residents
    FROM residents 
    WHERE barangay_id = ?
");
$stmt->bind_param("ii", $barangay_id, $barangay_id);
$stmt->execute();
$growth_result = $stmt->get_result()->fetch_assoc();
$residents_12_months_ago = $growth_result['residents_12_months_ago'] ?? 0;
$current_residents = $growth_result['current_residents'] ?? 0;

// Calculate growth rates
if ($residents_12_months_ago > 0) {
    $annual_growth_rate = (($current_residents - $residents_12_months_ago) / $residents_12_months_ago) * 100;
} else {
    $annual_growth_rate = ($current_residents > 0) ? 3.0 : 0;
}
$monthly_growth_rate = $annual_growth_rate / 12;

// Projected population
$projected_population = round($total_residents * (1 + ($annual_growth_rate / 100)));
$additional_residents = $projected_population - $total_residents;

// ====================== HOUSEHOLD STATISTICS ======================

// Total Households
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM households WHERE barangay_id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$total_households = $stmt->get_result()->fetch_assoc()['count'] ?? 0;

// Average household size
$average_household_size = 0;
if ($total_households > 0) {
    $average_household_size = round($total_residents / $total_households, 2);
}

// Household size distribution
$stmt = $conn->prepare("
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
        WHERE h.barangay_id = ?
        GROUP BY h.id
    ) AS household_sizes
    GROUP BY size_category
    ORDER BY 
        CASE 
            WHEN size_category = '1 Member' THEN 1
            WHEN size_category = '2 Members' THEN 2
            WHEN size_category = '3 Members' THEN 3
            WHEN size_category = '4 Members' THEN 4
            WHEN size_category = '5 Members' THEN 5
            WHEN size_category = '6 Members' THEN 6
            WHEN size_category = '7 Members' THEN 7
            WHEN size_category = '8 Members' THEN 8
            WHEN size_category = '9 Members' THEN 9
            WHEN size_category = '10 Members' THEN 10
            ELSE 11
        END
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$household_size_result = $stmt->get_result();

$household_size_labels = [];
$household_size_data = [];
$size_categories = [
    '1 Member', '2 Members', '3 Members', '4 Members', '5 Members',
    '6 Members', '7 Members', '8 Members', '9 Members', '10 Members', '11+ Members'
];

// Find most common household size
$most_common_household_size = 'N/A';
$most_common_count = 0;
$household_size_distribution = [];
foreach ($size_categories as $category) {
    $household_size_labels[] = $category;
    $household_size_data[] = 0;
}

while ($row = $household_size_result->fetch_assoc()) {
    $index = array_search($row['size_category'], $size_categories);
    if ($index !== false) {
        $household_size_data[$index] = $row['count'];
        $household_size_distribution[$row['size_category']] = $row['count'];
        if ($row['count'] > $most_common_count) {
            $most_common_count = $row['count'];
            $most_common_household_size = $row['size_category'];
        }
    }
}

// ====================== AGE DISTRIBUTION ======================

// Age Distribution with exact bracket classification
$stmt = $conn->prepare("
    SELECT
        CASE
            WHEN TIMESTAMPDIFF(DAY, birthdate, CURDATE()) BETWEEN 0 AND 28 THEN 'Newborn'
            WHEN TIMESTAMPDIFF(MONTH, birthdate, CURDATE()) BETWEEN 1 AND 11 THEN 'Infant'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 1 AND 4 THEN 'Under Five'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 5 AND 9 THEN 'School Age'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 10 AND 19 THEN 'Adolescent'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 20 AND 59 THEN 'Adult'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60 THEN 'Senior Citizen'
            ELSE 'Unknown'
        END AS age_bracket,
        COUNT(*) AS count
    FROM residents
    WHERE barangay_id = ? AND birthdate IS NOT NULL AND birthdate <= CURDATE()
    GROUP BY age_bracket
    ORDER BY
        CASE age_bracket
            WHEN 'Newborn' THEN 1
            WHEN 'Infant' THEN 2
            WHEN 'Under Five' THEN 3
            WHEN 'School Age' THEN 4
            WHEN 'Adolescent' THEN 5
            WHEN 'Adult' THEN 6
            WHEN 'Senior Citizen' THEN 7
            ELSE 8
        END
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$age_result = $stmt->get_result();

// Define all age brackets in correct order
$all_age_brackets = [
    'Newborn',
    'Infant',
    'Under Five',
    'School Age',
    'Adolescent',
    'Adult',
    'Senior Citizen',
    'Unknown'
];

$age_labels = [];
$age_data = [];
$age_distribution = [];

// Find highest and lowest age groups
$highest_age_group = 'N/A';
$lowest_age_group = 'N/A';
$highest_age_count = 0;
$lowest_age_count = PHP_INT_MAX;

// Initialize all brackets with 0
foreach ($all_age_brackets as $bracket) {
    $age_labels[] = $bracket;
    $age_data[] = 0;
    $age_distribution[$bracket] = 0;
}

// Fill actual data from database
while ($row = $age_result->fetch_assoc()) {
    $index = array_search($row['age_bracket'], $all_age_brackets);
    if ($index !== false) {
        $age_data[$index] = (int)$row['count'];
        $age_distribution[$row['age_bracket']] = (int)$row['count'];
        
        // Track highest and lowest groups
        if ((int)$row['count'] > $highest_age_count && $row['age_bracket'] != 'Unknown') {
            $highest_age_count = (int)$row['count'];
            $highest_age_group = $row['age_bracket'];
        }
        if ((int)$row['count'] < $lowest_age_count && $row['age_bracket'] != 'Unknown' && (int)$row['count'] > 0) {
            $lowest_age_count = (int)$row['count'];
            $lowest_age_group = $row['age_bracket'];
        }
    }
}

// Remove 'Unknown' from chart if it's 0
if (($age_data[7] ?? 0) == 0) {
    array_pop($age_labels);
    array_pop($age_data);
    unset($age_distribution['Unknown']);
}

// Residents without birthdate
$stmt = $conn->prepare("SELECT COUNT(*) as count FROM residents WHERE barangay_id = ? AND birthdate IS NULL");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$no_birthdate = $stmt->get_result()->fetch_assoc()['count'] ?? 0;

// ====================== GENDER AND SOCIETY DISTRIBUTION ======================

// Simple query to get gender distribution from the sex column
$stmt = $conn->prepare("
    SELECT 
        COALESCE(sex, 'Not Specified') as gender_category,
        COUNT(*) as total
    FROM residents
    WHERE barangay_id = ?
    GROUP BY sex
    ORDER BY total DESC
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$gender_society_result = $stmt->get_result();

// Initialize arrays for chart data
$gender_society_labels = [];
$gender_society_data = [];
$gender_society_details = [];

$gender_society_total = 0;
$total_gender_society_count = 0;
$not_specified_count = 0;

if ($gender_society_result->num_rows > 0) {
    while ($row = $gender_society_result->fetch_assoc()) {
        $category = trim($row['gender_category']);
        $count = (int)$row['total'];
        $total_gender_society_count += $count;
        
        if (!empty($category) && $category != 'Not Specified') {
            $gender_society_labels[] = $category;
            $gender_society_data[] = $count;
            $gender_society_details[] = [
                'category' => $category,
                'count' => $count
            ];
            $gender_society_total += $count;
        } else {
            // Count not specified separately
            $not_specified_count = $count;
        }
    }
    
    // Add Not Specified if it exists
    if ($not_specified_count > 0) {
        $gender_society_labels[] = 'Not Specified';
        $gender_society_data[] = $not_specified_count;
        $gender_society_details[] = [
            'category' => 'Not Specified',
            'count' => $not_specified_count
        ];
        $gender_society_total += $not_specified_count;
    }
}

// If no specific gender data was found
if ($gender_society_total == 0) {
    $gender_society_labels = ['No Gender Data Collected'];
    $gender_society_data = [0];
    $gender_society_details = [];
    $gender_society_total = 0;
    $total_gender_society_count = 0;
}

// ====================== VULNERABLE PERSONS ======================

// Age-based vulnerable groups
$stmt = $conn->prepare("
    SELECT 
        CASE 
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) < 1 THEN 'Infant (0-1 year)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 1 AND 4 THEN 'Child (1-4 years)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) BETWEEN 5 AND 9 THEN 'School Age (5-9 years)'
            WHEN TIMESTAMPDIFF(YEAR, birthdate, CURDATE()) >= 60 THEN 'Senior Citizen (60+ years)'
            ELSE 'Not Vulnerable by Age'
        END AS vulnerable_age_group,
        COUNT(*) as count
    FROM residents 
    WHERE barangay_id = ? AND birthdate IS NOT NULL
    GROUP BY vulnerable_age_group
    HAVING vulnerable_age_group != 'Not Vulnerable by Age'
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$vulnerable_age_result = $stmt->get_result();

$vulnerable_age_labels = [];
$vulnerable_age_data = [];
$total_age_vulnerable = 0;
while ($row = $vulnerable_age_result->fetch_assoc()) {
    $vulnerable_age_labels[] = $row['vulnerable_age_group'];
    $vulnerable_age_data[] = $row['count'];
    $total_age_vulnerable += $row['count'];
}

// Health risk groups
$stmt = $conn->prepare("
    SELECT 
        age_health_risk_group,
        COUNT(*) as count
    FROM residents 
    WHERE barangay_id = ? 
        AND age_health_risk_group IS NOT NULL 
        AND age_health_risk_group != ''
        AND age_health_risk_group != 'None'
    GROUP BY age_health_risk_group
    ORDER BY count DESC
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$health_risk_result = $stmt->get_result();

$health_risk_labels = [];
$health_risk_data = [];
$health_risk_details = [];
$total_health_risk_vulnerable = 0;
while ($row = $health_risk_result->fetch_assoc()) {
    $short_label = strlen($row['age_health_risk_group']) > 20 ? 
        substr($row['age_health_risk_group'], 0, 17) . '...' : 
        $row['age_health_risk_group'];
    
    $health_risk_labels[] = $short_label;
    $health_risk_data[] = $row['count'];
    $health_risk_details[] = [
        'category' => $row['age_health_risk_group'],
        'count' => $row['count']
    ];
    $total_health_risk_vulnerable += $row['count'];
}

// Homeless persons - Fixed syntax error
$stmt = $conn->prepare("
    SELECT COUNT(DISTINCT r.id) as homeless_count
    FROM residents r
    INNER JOIN households h ON r.household_id = h.id
    WHERE r.barangay_id = ? 
        AND (h.type_of_shelter LIKE '%No Home%'
            OR h.type_of_shelter LIKE '%Homeless%'
            OR h.type_of_shelter LIKE '%Temporary%'
            OR h.type_of_shelter = 'None'
            OR h.type_of_shelter IS NULL)
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$homeless_count = $stmt->get_result()->fetch_assoc()['homeless_count'] ?? 0;

// Total vulnerable persons estimate
$total_vulnerable_persons = $total_age_vulnerable + $total_health_risk_vulnerable + $homeless_count;

// Vulnerable summary for chart
$vulnerable_summary_labels = ['Age Vulnerable', 'Health Risk', 'Homeless'];
$vulnerable_summary_data = [$total_age_vulnerable, $total_health_risk_vulnerable, $homeless_count];

// ====================== DEMOGRAPHICS ======================

// Gender Distribution
$stmt = $conn->prepare("
    SELECT 
        COALESCE(sex, 'Unknown') as gender,
        COUNT(*) as count
    FROM residents
    WHERE barangay_id = ?
    GROUP BY gender
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$gender_result = $stmt->get_result();

$male_count = 0;
$female_count = 0;
$other_gender = 0;
while ($row = $gender_result->fetch_assoc()) {
    if ($row['gender'] == 'Male') {
        $male_count = $row['count'];
    } elseif ($row['gender'] == 'Female') {
        $female_count = $row['count'];
    } else {
        $other_gender += $row['count'];
    }
}

// Educational Attainment
$stmt = $conn->prepare("
    SELECT
        CASE
            WHEN educational_attainment IS NULL OR educational_attainment = '' THEN 'Not Specified'
            WHEN educational_attainment IN ('None', 'N') THEN 'No Formal Education'
            WHEN educational_attainment IN ('Elementary', 'ES', 'EG', 'K') THEN 'Elementary'
            WHEN educational_attainment IN ('High School', 'HS', 'HG') THEN 'High School'
            WHEN educational_attainment IN ('Vocational', 'V') THEN 'Vocational'
            WHEN educational_attainment IN ('College', 'CU', 'CG', 'PG') THEN 'College'
            ELSE 'Other'
        END AS education_category,
        COUNT(*) AS count
    FROM residents
    WHERE barangay_id = ?
    GROUP BY education_category
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$education_result = $stmt->get_result();

$education_labels = [];
$education_data = [];
$education_distribution = [];

// Find highest and lowest education levels
$highest_education_level = 'N/A';
$lowest_education_level = 'N/A';
$highest_education_count = 0;
$lowest_education_count = PHP_INT_MAX;

while ($row = $education_result->fetch_assoc()) {
    $education_labels[] = $row['education_category'];
    $education_data[] = $row['count'];
    $education_distribution[$row['education_category']] = $row['count'];
    
    // Track highest and lowest education levels (excluding Not Specified)
    if ($row['education_category'] != 'Not Specified') {
        if ($row['count'] > $highest_education_count) {
            $highest_education_count = $row['count'];
            $highest_education_level = $row['education_category'];
        }
        if ($row['count'] < $lowest_education_count && $row['count'] > 0) {
            $lowest_education_count = $row['count'];
            $lowest_education_level = $row['education_category'];
        }
    }
}

// Occupation Distribution
$stmt = $conn->prepare("
    SELECT
        COALESCE(occupation, 'Not Specified') as occupation,
        COUNT(*) as count
    FROM residents
    WHERE barangay_id = ?
    GROUP BY occupation
    ORDER BY count DESC
    LIMIT 10
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$occupation_result = $stmt->get_result();

$occupation_labels = [];
$occupation_data = [];
$top_occupation = 'N/A';
$top_occupation_count = 0;

while ($row = $occupation_result->fetch_assoc()) {
    $occupation_labels[] = $row['occupation'];
    $occupation_data[] = $row['count'];
    if ($row['occupation'] != 'Not Specified' && $row['count'] > $top_occupation_count) {
        $top_occupation = $row['occupation'];
        $top_occupation_count = $row['count'];
    }
}

// ====================== ECONOMIC STATISTICS ======================

// Household Income
$stmt = $conn->prepare("
    SELECT 
        COALESCE(SUM(monthly_income), 0) AS total_income,
        COALESCE(AVG(monthly_income), 0) AS avg_income,
        COUNT(CASE WHEN monthly_income IS NULL OR monthly_income = 0 THEN 1 END) as no_income_count,
        COUNT(*) as total_households_count
    FROM households
    WHERE barangay_id = ?
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$income_result = $stmt->get_result()->fetch_assoc();
$household_income = $income_result['total_income'] ?? 0;
$avg_household_income = $income_result['avg_income'] ?? 0;
$no_income_count = $income_result['no_income_count'] ?? 0;

// Income brackets
$stmt = $conn->prepare("
    SELECT
        CASE
            WHEN monthly_income <= 5000 THEN 'Below ₱5,000'
            WHEN monthly_income BETWEEN 5001 AND 10000 THEN '₱5,001 - ₱10,000'
            WHEN monthly_income BETWEEN 10001 AND 20000 THEN '₱10,001 - ₱20,000'
            WHEN monthly_income BETWEEN 20001 AND 30000 THEN '₱20,001 - ₱30,000'
            WHEN monthly_income BETWEEN 30001 AND 40000 THEN '₱30,001 - ₱40,000'
            WHEN monthly_income > 40000 THEN 'Above ₱40,000'
            ELSE 'Not Specified'
        END AS income_bracket,
        COUNT(*) as count
    FROM households
    WHERE barangay_id = ?
    GROUP BY income_bracket
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$income_brackets_result = $stmt->get_result();

$income_bracket_labels = [];
$income_bracket_data = [];
while ($row = $income_brackets_result->fetch_assoc()) {
    $income_bracket_labels[] = $row['income_bracket'];
    $income_bracket_data[] = $row['count'];
}

// ====================== CERTIFICATE ISSUANCE ======================

$stmt = $conn->prepare("
    SELECT
        ci.certificate_type,
        COUNT(*) AS total,
        DATE_FORMAT(ci.issued_at, '%Y-%m') AS period
    FROM certificate_issuances ci
    INNER JOIN residents r ON ci.resident_id = r.id
    WHERE r.barangay_id = ?
    AND ci.issued_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ci.certificate_type, DATE_FORMAT(ci.issued_at, '%Y-%m')
    ORDER BY period DESC, total DESC
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$certificate_result = $stmt->get_result();

$certificate_data = [];
$most_issued_certificate = 'N/A';
$most_issued_count = 0;
while ($row = $certificate_result->fetch_assoc()) {
    $certificate_data[] = $row;
    if ($row['total'] > $most_issued_count) {
        $most_issued_count = $row['total'];
        $most_issued_certificate = $row['certificate_type'];
    }
}
$certificate_preview = array_slice($certificate_data, 0, 5);

// ====================== MESSAGES ======================

// First, let's check what columns exist in the messages table
try {
    $unread_count = 0;
    
    // Try different possible column names for messages table
    // Option 1: Check if recipient_id and is_read columns exist
    $unread_query = "
        SELECT COUNT(*) as count
        FROM messages m
        WHERE m.recipient_id = ? AND m.is_read = 0
    ";
    
    $stmt = $conn->prepare($unread_query);
    if ($stmt) {
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $unread_result = $stmt->get_result();
        $unread_count = $unread_result->fetch_assoc()['count'] ?? 0;
    } else {
        // If that fails, try a simpler query
        $simple_query = "SELECT COUNT(*) as count FROM messages WHERE is_read = 0";
        $stmt = $conn->prepare($simple_query);
        if ($stmt) {
            $stmt->execute();
            $unread_result = $stmt->get_result();
            $unread_count = $unread_result->fetch_assoc()['count'] ?? 0;
        }
    }
    
} catch (Exception $e) {
    // If there's any error, set unread count to 0
    $unread_count = 0;
    error_log("Messages query error: " . $e->getMessage());
}

// If the messages table doesn't exist or has issues, set to 0
if (!isset($unread_count)) {
    $unread_count = 0;
}
// ====================== ANIMAL STATISTICS ======================

// Total Animals
$stmt = $conn->prepare("
    SELECT 
        COALESCE(SUM(total_quantity), 0) as total_animals,
        COUNT(DISTINCT household_id) as households_with_animals,
        COUNT(*) as animal_records
    FROM household_animals
    WHERE household_id IN (
        SELECT id FROM households WHERE barangay_id = ?
    )
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$animal_summary_result = $stmt->get_result()->fetch_assoc();
$total_animals = $animal_summary_result['total_animals'] ?? 0;
$households_with_animals = $animal_summary_result['households_with_animals'] ?? 0;
$animal_records = $animal_summary_result['animal_records'] ?? 0;

// Calculate average animals per household
$avg_animals_per_household = 0;
if ($households_with_animals > 0) {
    $avg_animals_per_household = round($total_animals / $households_with_animals, 1);
}

// Animal distribution by kind/type
$stmt = $conn->prepare("
    SELECT 
        CASE 
            WHEN animal_species = 'Others' AND custom_species IS NOT NULL AND custom_species != '' 
            THEN custom_species 
            ELSE animal_species 
        END as animal_type,
        SUM(total_quantity) as total_count
    FROM household_animals
    WHERE household_id IN (
        SELECT id FROM households WHERE barangay_id = ?
    )
    GROUP BY 
        CASE 
            WHEN animal_species = 'Others' AND custom_species IS NOT NULL AND custom_species != '' 
            THEN custom_species 
            ELSE animal_species 
        END
    ORDER BY total_count DESC
    LIMIT 10
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$animal_type_result = $stmt->get_result();

$animal_type_labels = [];
$animal_type_data = [];
$animal_type_details = [];
while ($row = $animal_type_result->fetch_assoc()) {
    $animal_type_labels[] = $row['animal_type'];
    $animal_type_data[] = $row['total_count'];
    $animal_type_details[] = [
        'type' => $row['animal_type'],
        'count' => $row['total_count']
    ];
}

// Animal gender distribution (Male vs Female)
$stmt = $conn->prepare("
    SELECT 
        'Male' as gender,
        COALESCE(SUM(male_count), 0) as total
    FROM household_animals
    WHERE household_id IN (
        SELECT id FROM households WHERE barangay_id = ?
    )
    UNION ALL
    SELECT 
        'Female' as gender,
        COALESCE(SUM(female_count), 0) as total
    FROM household_animals
    WHERE household_id IN (
        SELECT id FROM households WHERE barangay_id = ?
    )
");
$stmt->bind_param("ii", $barangay_id, $barangay_id);
$stmt->execute();
$animal_gender_result = $stmt->get_result();

$animal_gender_labels = [];
$animal_gender_data = [];
while ($row = $animal_gender_result->fetch_assoc()) {
    $animal_gender_labels[] = $row['gender'];
    $animal_gender_data[] = $row['total'];
}

// Vaccination status
$stmt = $conn->prepare("
    SELECT 
        'Vaccinated' as status,
        COALESCE(SUM(vaccinated_count), 0) as total
    FROM household_animals
    WHERE household_id IN (
        SELECT id FROM households WHERE barangay_id = ?
    )
    UNION ALL
    SELECT 
        'Not Vaccinated' as status,
        COALESCE(SUM(not_vaccinated_count), 0) as total
    FROM household_animals
    WHERE household_id IN (
        SELECT id FROM households WHERE barangay_id = ?
    )
");
$stmt->bind_param("ii", $barangay_id, $barangay_id);
$stmt->execute();
$animal_vaccination_result = $stmt->get_result();

$animal_vaccination_labels = [];
$animal_vaccination_data = [];
while ($row = $animal_vaccination_result->fetch_assoc()) {
    $animal_vaccination_labels[] = $row['status'];
    $animal_vaccination_data[] = $row['total'];
}

// Most common animals (for quick stats)
$stmt = $conn->prepare("
    SELECT 
        CASE 
            WHEN animal_species = 'Others' AND custom_species IS NOT NULL AND custom_species != '' 
            THEN custom_species 
            ELSE animal_species 
        END as animal_type,
        SUM(total_quantity) as total_count
    FROM household_animals
    WHERE household_id IN (
        SELECT id FROM households WHERE barangay_id = ?
    )
    GROUP BY 
        CASE 
            WHEN animal_species = 'Others' AND custom_species IS NOT NULL AND custom_species != '' 
            THEN custom_species 
            ELSE animal_species 
        END
    ORDER BY total_count DESC
    LIMIT 3
");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$top_animals_result = $stmt->get_result();
$top_animals = [];
while ($row = $top_animals_result->fetch_assoc()) {
    $top_animals[] = $row;
}

// Now close the connection
$conn->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barangay Dashboard - Biliran Provincial Information Management and Reporting System</title>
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
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            width: calc(100% - 250px);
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
        .content {
            flex: 1;
            padding: 30px;
            overflow-y: auto;
        }
        /* Override Bootstrap container padding for full width */
        .container-fluid {
            padding-left: 0;
            padding-right: 0;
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
            margin-bottom: 20px;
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
        .chart-container {
            position: relative;
            height: 300px;
            margin-top: 20px;
            width: 100%;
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
        .notification-badge {
            background: #EF4444;
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 10px;
            margin-left: 5px;
        }
        .view-more-container {
            text-align: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid rgba(0, 0, 0, 0.05);
        }
        .view-more-btn {
            background: #3B82F6;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: background 0.3s ease;
        }
        .view-more-btn:hover {
            background: #2563EB;
        }
        .descriptive-summary {
            background: rgba(249, 250, 251, 0.8);
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
            border-left: 4px solid #3B82F6;
        }
        .descriptive-summary h4 {
            font-size: 16px;
            color: #333;
            margin-bottom: 10px;
            font-weight: 600;
        }
        .descriptive-summary p {
            color: #666;
            line-height: 1.6;
            margin-bottom: 0;
        }
        .descriptive-summary strong {
            color: #3B82F6;
        }
        .chart-with-summary {
            display: flex;
            flex-direction: column;
            gap: 20px;
            margin-top: 20px;
        }
        .activity-list {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 30px;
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
        
        /* Mobile responsive adjustments */
        @media (max-width: 992px) {
            .main-content {
                width: 100%;
            }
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
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .chart-container {
                height: 250px;
            }
        }
        
        @media (max-width: 576px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .chart-container {
                height: 200px;
            }
            .top-bar {
                padding: 15px 20px;
            }
            .top-bar .title h1 {
                font-size: 20px;
            }
            .content {
                padding: 15px;
            }
            .card {
                padding: 15px;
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
            <a href="residents.php?barangay_id=<?php echo $barangay_id; ?>">
                <i class="fas fa-users"></i>
                <span>Households</span>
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
                <h1>Barangay Dashboard</h1>
                <p><?php echo htmlspecialchars($barangay_name); ?> (<?php echo htmlspecialchars($municipality_name); ?>)</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">
            <!-- Bootstrap Grid System - UPDATED LAYOUT -->
            <div class="container-fluid">
                <!-- First Row: Barangay Summary and Population Overview with Side Cards -->
                <div class="row">
                    <!-- Main Content Area - 8 columns -->
                    <div class="col-lg-8 col-md-12">
                        
                        <!-- Barangay Summary -->
                        <div class="card">
                            <h3>Barangay Summary</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_residents); ?></div>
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
                                    <div class="number"><?php echo number_format($new_residents_this_month); ?></div>
                                    <div class="label">New This Month</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($annual_growth_rate, 1); ?>%</div>
                                    <div class="label">Annual Growth</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($projected_population); ?></div>
                                    <div class="label">Projected Next Year</div>
                                </div>
                            </div>
                            <div class="descriptive-summary">
                                <h4>Descriptive Summary</h4>
                                <p>
                                    As of the current reporting period, the barangay has a total of 
                                    <strong><?php echo number_format($total_residents); ?></strong> registered residents residing in 
                                    <strong><?php echo number_format($total_households); ?></strong> households, with an average household size of 
                                    <strong><?php echo number_format($average_household_size, 2); ?></strong> persons.
                                    A total of <strong><?php echo number_format($new_residents_this_month); ?></strong> new residents were recorded this month.
                                    Based on the current annual growth rate of <strong><?php echo number_format($annual_growth_rate, 1); ?>%</strong>,
                                    the projected population for the next year is estimated at 
                                    <strong><?php echo number_format($projected_population); ?></strong> residents.
                                </p>
                            </div>
                        </div>

                        <!-- Population Overview -->
                        <div class="card">
                            <h3>Population Overview</h3>
                            <div class="stats-grid">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($monthly_growth_rate, 2); ?>%</div>
                                    <div class="label">Monthly Rate</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($additional_residents); ?></div>
                                    <div class="label">Additional Expected</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_residents); ?></div>
                                    <div class="label">Current Population</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($projected_population); ?></div>
                                    <div class="label">Projected Population</div>
                                </div>
                            </div>
                            <div class="descriptive-summary">
                                <h4>Statistical Summary</h4>
                                <p>
                                    The current population stands at <strong><?php echo number_format($total_residents); ?></strong>.
                                    With a monthly growth rate of <strong><?php echo number_format($monthly_growth_rate, 2); ?>%</strong>,
                                    an additional <strong><?php echo number_format($additional_residents); ?></strong> residents are projected.
                                    This results in an estimated population of 
                                    <strong><?php echo number_format($projected_population); ?></strong> within the next reporting period.
                                </p>
                            </div>
                        </div>

                    </div>
                    
                    <!-- Side Panels Area - 4 columns -->
                    <div class="col-lg-4 col-md-12">
                        <!-- Recent Activities -->
                        <div class="activity-list">
                            <h3>Recent Activities</h3>
                            <div class="activity-item">
                                <i class="fas fa-user-plus"></i>
                                <div class="text">
                                    <div class="title">New Residents This Month</div>
                                    <div class="subtitle"><?php echo number_format($new_residents_this_month); ?> new residents</div>
                                </div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-home"></i>
                                <div class="text">
                                    <div class="title">Total Households</div>
                                    <div class="subtitle"><?php echo number_format($total_households); ?> households</div>
                                </div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-chart-line"></i>
                                <div class="text">
                                    <div class="title">Annual Growth Rate</div>
                                    <div class="subtitle"><?php echo number_format($annual_growth_rate, 1); ?>%</div>
                                </div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-heartbeat"></i>
                                <div class="text">
                                    <div class="title">Vulnerable Persons</div>
                                    <div class="subtitle"><?php echo number_format($total_vulnerable_persons); ?> monitored</div>
                                </div>
                            </div>
                        </div>

                        <!-- Quick Statistics -->
                        <div class="activity-list">
                            <h3>Quick Statistics</h3>
                            <div class="activity-item">
                                <i class="fas fa-male"></i>
                                <div class="text">
                                    <div class="title">Male Residents</div>
                                    <div class="subtitle"><?php echo number_format($male_count); ?> persons</div>
                                </div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-female"></i>
                                <div class="text">
                                    <div class="title">Female Residents</div>
                                    <div class="subtitle"><?php echo number_format($female_count); ?> persons</div>
                                </div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-paw"></i>
                                <div class="text">
                                    <div class="title">Total Animals</div>
                                    <div class="subtitle"><?php echo number_format($total_animals); ?> animals recorded</div>
                                </div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-users"></i>
                                <div class="text">
                                    <div class="title">Gender & Society Categories</div>
                                    <div class="subtitle"><?php echo count($gender_society_labels); ?> active categories</div>
                                </div>
                            </div>
                            <div class="activity-item">
                                <i class="fas fa-graduation-cap"></i>
                                <div class="text">
                                    <div class="title">Highest Education</div>
                                    <div class="subtitle">
                                        <?php 
                                        $highest_edu = '';
                                        $highest_count = 0;
                                        foreach ($education_data as $index => $count) {
                                            if ($count > $highest_count && $education_labels[$index] != 'Not Specified') {
                                                $highest_count = $count;
                                                $highest_edu = $education_labels[$index];
                                            }
                                        }
                                        echo $highest_edu ?: 'No data';
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Second Row: FULL-WIDTH CHARTS AND CARDS -->
                <div class="row">
                    <div class="col-12">
                        
                        <!-- Gender and Society Distribution -->
                        <div class="card">
                            <h3>Gender and Society Distribution</h3>
                            <div class="stats-grid" style="margin-bottom: 20px;">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($gender_society_total); ?></div>
                                    <div class="label">Total Categorized</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_residents - $gender_society_total); ?></div>
                                    <div class="label">Not Categorized</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo count($gender_society_labels); ?></div>
                                    <div class="label">Categories</div>
                                </div>
                            </div>
                            
                            <?php if (!empty($gender_society_labels) && $gender_society_labels[0] !== 'No Gender/Society Data Collected'): ?>
                            <div class="chart-with-summary">
                                <div class="chart-container">
                                    <canvas id="genderSocietyChart"></canvas>
                                </div>
                                <div class="descriptive-summary">
                                    <h4>Descriptive Summary</h4>
                                    <p>
                                        Out of the total residents recorded, 
                                        <strong><?php echo number_format($gender_society_total); ?></strong> individuals have been categorized under Gender and Society,
                                        while <strong><?php echo number_format($total_residents - $gender_society_total); ?></strong> residents remain uncategorized.
                                        The data reflects <strong><?php echo count($gender_society_labels); ?></strong> identified category group(s).
                                        <?php if ($gender_society_total == 0): ?>
                                            Currently, no Gender and Society data has been recorded for the barangay.
                                        <?php else: ?>
                                            This distribution provides insight into gender and social representation within the community.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                            
                            <?php if (!empty($gender_society_details)): ?>
                            <div style="margin-top: 20px; max-height: 200px; overflow-y: auto; font-size: 12px;">
                                <table style="width: 100%; border-collapse: collapse;">
                                    <thead>
                                        <tr style="background: rgba(139, 92, 246, 0.1);">
                                            <th style="padding: 8px; text-align: left;">Gender/Society Identity</th>
                                            <th style="padding: 8px; text-align: right;">Count</th>
                                            <th style="padding: 8px; text-align: right;">Percentage</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $total_displayed = array_sum(array_column($gender_society_details, 'count'));
                                        foreach ($gender_society_details as $detail): 
                                            $percentage = $total_displayed > 0 ? ($detail['count'] / $total_displayed) * 100 : 0;
                                        ?>
                                        <tr style="border-bottom: 1px solid rgba(0,0,0,0.05);">
                                            <td style="padding: 8px;"><?php echo htmlspecialchars($detail['category']); ?></td>
                                            <td style="padding: 8px; text-align: right;"><?php echo number_format($detail['count']); ?></td>
                                            <td style="padding: 8px; text-align: right;"><?php echo number_format($percentage, 1); ?>%</td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php if (($total_residents - $gender_society_total) > 0): ?>
                                        <tr style="border-bottom: 1px solid rgba(0,0,0,0.05); background: rgba(0,0,0,0.02);">
                                            <td style="padding: 8px; font-style: italic;">Not Specified/Uncategorized</td>
                                            <td style="padding: 8px; text-align: right;"><?php echo number_format($total_residents - $gender_society_total); ?></td>
                                            <td style="padding: 8px; text-align: right;">
                                                <?php 
                                                $unspecified_percentage = $total_residents > 0 ? (($total_residents - $gender_society_total) / $total_residents) * 100 : 0;
                                                echo number_format($unspecified_percentage, 1); 
                                                ?>%
                                            </td>
                                        </tr>
                                        <?php endif; ?>
                                        <tr style="background: rgba(59, 130, 246, 0.05); font-weight: bold;">
                                            <td style="padding: 8px;">Total Residents</td>
                                            <td style="padding: 8px; text-align: right;"><?php echo number_format($total_residents); ?></td>
                                            <td style="padding: 8px; text-align: right;">100.0%</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <?php endif; ?>
                            <?php else: ?>
                            <div class="descriptive-summary">
                                <h4>Descriptive Summary</h4>
                                <p>
                                    Out of the total residents recorded, 
                                    <strong>0</strong> individuals have been categorized under Gender and Society,
                                    while <strong><?php echo number_format($total_residents); ?></strong> residents remain uncategorized.
                                    Currently, no Gender and Society data has been recorded for the barangay.
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Vulnerable Persons Summary -->
                        <div class="card">
                            <h3>Vulnerable Persons Summary</h3>
                            <div class="stats-grid" style="margin-bottom: 20px;">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_vulnerable_persons); ?></div>
                                    <div class="label">Total Vulnerable</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_age_vulnerable); ?></div>
                                    <div class="label">Age Risk</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_health_risk_vulnerable); ?></div>
                                    <div class="label">Health Risk</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($homeless_count); ?></div>
                                    <div class="label">Homeless</div>
                                </div>
                            </div>
                            
                            <?php if ($total_vulnerable_persons > 0): ?>
                            <div class="chart-with-summary">
                                <div class="chart-container">
                                    <canvas id="vulnerableSummaryChart"></canvas>
                                </div>
                                <div class="descriptive-summary">
                                    <h4>Statistical Summary</h4>
                                    <p>
                                        The barangay has recorded a total of <strong><?php echo number_format($total_vulnerable_persons); ?></strong> vulnerable individuals.
                                        These include <strong><?php echo number_format($total_age_vulnerable); ?></strong> residents classified under age-related risk,
                                        <strong><?php echo number_format($total_health_risk_vulnerable); ?></strong> under health-related risk, and 
                                        <strong><?php echo number_format($homeless_count); ?></strong> identified as homeless.
                                        This information supports targeted social and welfare interventions.
                                    </p>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="descriptive-summary">
                                <h4>Statistical Summary</h4>
                                <p>
                                    The barangay has recorded a total of <strong>0</strong> vulnerable individuals.
                                    These include <strong>0</strong> residents classified under age-related risk,
                                    <strong>0</strong> under health-related risk, and 
                                    <strong>0</strong> identified as homeless.
                                    No vulnerable persons have been recorded during this period.
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Vulnerable Persons Details -->
                        <?php if ($total_vulnerable_persons > 0): ?>
                        <div class="card">
                            <h3>Vulnerable Persons Details</h3>
                            <div class="row">
                                
                                <?php if (!empty($vulnerable_age_labels)): ?>
                                <!-- Age Classification Chart -->
                                <div class="col-md-6">
                                    <h4 style="font-size: 14px; margin-bottom: 10px; color: #555;">Vulnerable Age Groups</h4>
                                    <div class="chart-container">
                                        <canvas id="ageVulnerableChart"></canvas>
                                    </div>
                                    <div class="descriptive-summary" style="margin-top: 15px;">
                                        <h5 style="font-size: 14px; margin-bottom: 8px;">Age Risk Analysis</h5>
                                        <p style="font-size: 12px;">
                                            Age-based vulnerability analysis shows distribution across different risk categories.
                                            Total age-vulnerable residents: <strong><?php echo number_format($total_age_vulnerable); ?></strong>.
                                            This data helps identify specific age groups requiring special attention and support.
                                        </p>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($health_risk_labels)): ?>
                                <!-- Health Risk Group Chart -->
                                <div class="col-md-6">
                                    <h4 style="font-size: 14px; margin-bottom: 10px; color: #555;">Health Risk Groups</h4>
                                    <div class="chart-container">
                                        <canvas id="healthRiskChart"></canvas>
                                    </div>
                                    <div class="descriptive-summary" style="margin-top: 15px;">
                                        <h5 style="font-size: 14px; margin-bottom: 8px;">Health Risk Analysis</h5>
                                        <p style="font-size: 12px;">
                                            Health risk classification identifies <strong><?php echo number_format($total_health_risk_vulnerable); ?></strong> residents
                                            with specific health conditions requiring monitoring or intervention.
                                            This supports health service planning and resource allocation.
                                        </p>
                                    </div>
                                    <?php if (!empty($health_risk_details)): ?>
                                    <div style="margin-top: 15px; max-height: 150px; overflow-y: auto; font-size: 12px;">
                                        <table style="width: 100%; border-collapse: collapse;">
                                            <thead>
                                                <tr style="background: rgba(59, 130, 246, 0.1);">
                                                    <th style="padding: 5px; text-align: left;">Category</th>
                                                    <th style="padding: 5px; text-align: right;">Count</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($health_risk_details as $detail): ?>
                                                <tr style="border-bottom: 1px solid rgba(0,0,0,0.05);">
                                                    <td style="padding: 5px;"><?php echo htmlspecialchars($detail['category']); ?></td>
                                                    <td style="padding: 5px; text-align: right;"><?php echo number_format($detail['count']); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                
                            </div>
                            
                            <!-- Homeless Information -->
                            <?php if ($homeless_count > 0): ?>
                            <div style="margin-top: 20px; padding: 15px; background: rgba(239, 68, 68, 0.1); border-radius: 10px;">
                                <h4 style="font-size: 14px; margin-bottom: 10px; color: #555;">Homeless Persons</h4>
                                <div style="display: flex; align-items: center; gap: 15px;">
                                    <div style="font-size: 24px; font-weight: bold; color: #EF4444;">
                                        <?php echo number_format($homeless_count); ?>
                                    </div>
                                    <div style="font-size: 13px; color: #666;">
                                        Residents in households with no permanent shelter
                                    </div>
                                </div>
                                <div class="descriptive-summary" style="margin-top: 15px;">
                                    <h5 style="font-size: 14px; margin-bottom: 8px;">Homelessness Summary</h5>
                                    <p style="font-size: 12px;">
                                        The barangay has identified <strong><?php echo number_format($homeless_count); ?></strong> residents
                                        living in households without permanent shelter. This data is critical for housing assistance
                                        programs and social welfare interventions targeting homelessness reduction.
                                    </p>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Age Distribution -->
                        <div class="card">
                            <h3>Age Distribution 
                                <?php if ($no_birthdate > 0): ?>
                                    <span style="font-size: 12px; color: #666; font-weight: normal;">
                                        (<?php echo $no_birthdate; ?> without birthdate)
                                    </span>
                                <?php endif; ?>
                            </h3>
                            <?php if (!empty($age_labels)): ?>
                                <div class="chart-container">
                                    <canvas id="ageBracketChart"></canvas>
                                </div>
                                <div class="descriptive-summary">
                                    <h4>Descriptive Summary</h4>
                                    <p>
                                        The age distribution illustrates the spread of residents across different age groups.
                                        <?php if ($highest_age_group != 'N/A' && $lowest_age_group != 'N/A'): ?>
                                            The largest portion of the population falls within the 
                                            <strong><?php echo $highest_age_group; ?></strong> age bracket, while the smallest group is 
                                            <strong><?php echo $lowest_age_group; ?></strong>.
                                        <?php endif; ?>
                                        This distribution highlights the barangay's demographic structure and dependency trends.
                                        <?php if ($no_birthdate > 0): ?>
                                            Note: <strong><?php echo $no_birthdate; ?></strong> residents have no recorded birthdate.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            <?php else: ?>
                                <div class="descriptive-summary">
                                    <h4>Descriptive Summary</h4>
                                    <p>No age distribution data available. Age data has not been recorded for residents in this barangay.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Gender Distribution -->
                        <div class="card">
                            <h3>Gender Distribution</h3>
                            <div class="chart-with-summary">
                                <div class="chart-container">
                                    <canvas id="genderChart"></canvas>
                                </div>
                                <div class="descriptive-summary">
                                    <h4>Statistical Summary</h4>
                                    <p>
                                        Gender-based data indicates a total of <strong><?php echo number_format($male_count); ?></strong> male residents
                                        and <strong><?php echo number_format($female_count); ?></strong> female residents.
                                        This distribution provides a balanced view of the barangay population
                                        and supports gender-sensitive planning and programs.
                                        <?php if ($other_gender > 0): ?>
                                            Additionally, <strong><?php echo number_format($other_gender); ?></strong> residents have other or unspecified gender classifications.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Educational Attainment -->
                        <div class="card">
                            <h3>Educational Attainment</h3>
                            <?php if (!empty($education_labels)): ?>
                                <div class="chart-with-summary">
                                    <div class="chart-container">
                                        <canvas id="educationChart"></canvas>
                                    </div>
                                    <div class="descriptive-summary">
                                        <h4>Descriptive Summary</h4>
                                        <p>
                                            Educational attainment data shows varying levels of education among residents.
                                            <?php if ($highest_education_level != 'N/A' && $lowest_education_level != 'N/A'): ?>
                                                The majority have reached the <strong><?php echo $highest_education_level; ?></strong> level,
                                                while the smallest group consists of those with 
                                                <strong><?php echo $lowest_education_level; ?></strong> attainment.
                                            <?php endif; ?>
                                            This information assists in planning educational and livelihood initiatives
                                            to address gaps in educational attainment across the community.
                                        </p>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="descriptive-summary">
                                    <h4>Descriptive Summary</h4>
                                    <p>No educational attainment data has been recorded for residents in this barangay.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Household Income Statistics -->
                        <div class="card">
                            <h3>Household Income Statistics</h3>
                            <div class="income-display">
                                <div class="income-label">Total Household Monthly Income:</div>
                                <div class="income-amount">Php <?php echo number_format($household_income, 2); ?></div>
                            </div>
                            <div style="text-align: center; margin-top: 10px;">
                                <p>Average Income: Php <?php echo number_format($avg_household_income, 2); ?></p>
                                <p style="font-size: 12px; color: #666;"><?php echo $no_income_count; ?> households without income data</p>
                            </div>
                            
                            <?php if (!empty($income_bracket_labels)): ?>
                            <div class="chart-container">
                                <canvas id="incomeBracketChart"></canvas>
                            </div>
                            <div class="descriptive-summary">
                                <h4>Statistical Summary</h4>
                                <p>
                                    The total combined monthly household income in the barangay amounts to 
                                    <strong>Php <?php echo number_format($household_income, 2); ?></strong>,
                                    with an average household income of 
                                    <strong>Php <?php echo number_format($avg_household_income, 2); ?></strong>.
                                    A total of <strong><?php echo $no_income_count; ?></strong> household(s) currently have no recorded income data.
                                    This economic profile supports financial planning and poverty alleviation programs.
                                </p>
                            </div>
                            <?php else: ?>
                            <div class="descriptive-summary">
                                <h4>Statistical Summary</h4>
                                <p>
                                    No household income data has been recorded for this barangay.
                                    Income statistics are essential for economic planning and resource allocation.
                                    Please ensure household income data is collected during profiling activities.
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Household Size Distribution -->
                        <div class="card">
                            <h3>Household Size Distribution</h3>
                            <div class="chart-container">
                                <canvas id="householdSizeChart"></canvas>
                            </div>
                            <div class="descriptive-summary">
                                <h4>Descriptive Summary</h4>
                                <p>
                                    Household size distribution reveals variations in family composition across the barangay.
                                    <?php if ($most_common_household_size != 'N/A'): ?>
                                        Most households fall within the <strong><?php echo $most_common_household_size; ?></strong> range,
                                        providing insight into housing density and family structure.
                                    <?php endif; ?>
                                    This data assists in planning housing programs, social services, and resource allocation
                                    based on household composition and size.
                                </p>
                            </div>
                        </div>

                        <!-- Occupation Distribution -->
                        <div class="card">
                            <h3>Occupation Distribution (Top 10)</h3>
                            <?php if (!empty($occupation_labels)): ?>
                                <div class="chart-container">
                                    <canvas id="occupationChart"></canvas>
                                </div>
                                <div class="descriptive-summary">
                                    <h4>Statistical Summary</h4>
                                    <p>
                                        The occupation distribution highlights the top ten most common occupations among residents.
                                        <?php if ($top_occupation != 'N/A'): ?>
                                            The highest representation is observed in <strong><?php echo $top_occupation; ?></strong>,
                                            indicating the barangay's prevailing economic activities and workforce profile.
                                        <?php endif; ?>
                                        This occupational profile supports livelihood programs, employment initiatives,
                                        and economic development planning tailored to local workforce characteristics.
                                    </p>
                                </div>
                            <?php else: ?>
                                <div class="descriptive-summary">
                                    <h4>Statistical Summary</h4>
                                    <p>No occupation data has been recorded for residents in this barangay. Occupation information helps in understanding the local economy and planning livelihood programs.</p>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Animal Population Distribution -->
                        <div class="card">
                            <h3>Animal Population Distribution</h3>
                            
                            <!-- Animal Summary Stats -->
                            <div class="stats-grid" style="margin-bottom: 20px;">
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($total_animals); ?></div>
                                    <div class="label">Total Animals</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($households_with_animals); ?></div>
                                    <div class="label">Households</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo count($animal_type_labels); ?></div>
                                    <div class="label">Animal Types</div>
                                </div>
                                <div class="stat-item">
                                    <div class="number"><?php echo number_format($avg_animals_per_household, 1); ?></div>
                                    <div class="label">Avg per Household</div>
                                </div>
                            </div>
                            
                            <?php if ($total_animals > 0): ?>
                            <div class="row">
                                
                                <?php if (!empty($animal_type_labels)): ?>
                                <!-- Animal Type Distribution Chart -->
                                <div class="col-md-6">
                                    <h4 style="font-size: 14px; margin-bottom: 10px; color: #555;">Distribution by Animal Type</h4>
                                    <div class="chart-container">
                                        <canvas id="animalTypeChart"></canvas>
                                    </div>
                                    <div class="descriptive-summary" style="margin-top: 15px;">
                                        <h5 style="font-size: 14px; margin-bottom: 8px;">Animal Type Analysis</h5>
                                        <p style="font-size: 12px;">
                                            Animal population includes <strong><?php echo count($animal_type_labels); ?></strong> different types
                                            recorded across the barangay. The most common animal types reflect local agricultural practices
                                            and household economic activities.
                                        </p>
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Animal Gender & Vaccination Charts -->
                                <div class="col-md-6">
                                    <div style="margin-bottom: 20px;">
                                        <h4 style="font-size: 14px; margin-bottom: 10px; color: #555;">Gender Distribution</h4>
                                        <div class="chart-container">
                                            <canvas id="animalGenderChart"></canvas>
                                        </div>
                                        <div class="descriptive-summary" style="margin-top: 15px;">
                                            <h5 style="font-size: 14px; margin-bottom: 8px;">Gender Balance</h5>
                                            <p style="font-size: 12px;">
                                                Animal gender distribution shows the balance between male and female animals,
                                                important for breeding programs and population management planning.
                                            </p>
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <h4 style="font-size: 14px; margin-bottom: 10px; color: #555;">Vaccination Status</h4>
                                        <div class="chart-container">
                                            <canvas id="animalVaccinationChart"></canvas>
                                        </div>
                                        <div class="descriptive-summary" style="margin-top: 15px;">
                                            <h5 style="font-size: 14px; margin-bottom: 8px;">Health Management</h5>
                                            <p style="font-size: 12px;">
                                                Vaccination status tracking helps monitor animal health programs and disease prevention efforts
                                                within the barangay's animal population.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                
                            </div>
                            
                            <!-- Overall Animal Summary -->
                            <div class="descriptive-summary" style="margin-top: 20px;">
                                <h4>Descriptive Summary</h4>
                                <p>
                                    The barangay has recorded a total of <strong><?php echo number_format($total_animals); ?></strong> animals
                                    across <strong><?php echo number_format($households_with_animals); ?></strong> household(s),
                                    with an average of <strong><?php echo number_format($avg_animals_per_household, 1); ?></strong> animals per household.
                                    This data supports monitoring of animal ownership, vaccination programs, and agricultural planning.
                                    Proper animal population management contributes to food security and household income generation.
                                </p>
                            </div>
                            
                            <!-- Top Animals Information -->
                            <?php if (!empty($top_animals)): ?>
                            <div style="margin-top: 20px; padding: 15px; background: rgba(16, 185, 129, 0.1); border-radius: 10px;">
                                <h4 style="font-size: 14px; margin-bottom: 10px; color: #555;">Most Common Animals</h4>
                                <div class="row">
                                    <?php foreach ($top_animals as $index => $animal): ?>
                                    <div class="col-md-4">
                                        <div style="text-align: center; padding: 10px; background: rgba(255,255,255,0.5); border-radius: 8px;">
                                            <div style="font-size: 20px; font-weight: bold; color: #3B82F6;">
                                                <?php echo number_format($animal['total_count']); ?>
                                            </div>
                                            <div style="font-size: 12px; color: #666;">
                                                <?php echo htmlspecialchars($animal['animal_type']); ?>
                                            </div>
                                            <div style="font-size: 11px; color: #999; margin-top: 3px;">
                                                <?php 
                                                $percentage = $total_animals > 0 ? ($animal['total_count'] / $total_animals) * 100 : 0;
                                                echo number_format($percentage, 1) . '%';
                                                ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php else: ?>
                            <div class="descriptive-summary">
                                <h4>Descriptive Summary</h4>
                                <p>
                                    The barangay has recorded a total of <strong>0</strong> animals
                                    across <strong>0</strong> household(s).
                                    No animal data has been recorded yet for this barangay.
                                    Animals will appear here once added through household profiling activities.
                                    Animal population data supports agricultural planning and veterinary service allocation.
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Certificate Issuance -->
                        <div class="card">
                            <h3>Certificate Issuance (Last 12 Months)</h3>
                            <div class="table-container" id="certificateTableContainer">
                                <table class="table" id="certificateTable">
                                    <thead>
                                        <tr>
                                            <th>Certificate Type</th>
                                            <th>Month</th>
                                            <th>Total Issued</th>
                                        </tr>
                                    </thead>
                                    <tbody id="certificateTableBody">
                                        <?php if (!empty($certificate_preview)): ?>
                                            <?php foreach ($certificate_preview as $row): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($row['certificate_type']); ?></td>
                                                <td><?php echo date("F Y", strtotime($row['period'] . "-01")); ?></td>
                                                <td><?php echo number_format($row['total']); ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="3" style="text-align: center; color: #666;">No certificate issuance data available</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                                <?php if (count($certificate_data) > 5): ?>
                                <div class="view-more-container">
                                    <button class="view-more-btn" id="viewMoreBtn" onclick="toggleCertificateTable()">
                                        <span class="btn-text">View More</span>
                                        <i class="fas fa-chevron-down"></i>
                                    </button>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="descriptive-summary">
                                <h4>Statistical Summary</h4>
                                <p>
                                    Within the last 12 months, the barangay has issued multiple certificates to residents.
                                    <?php if ($most_issued_certificate != 'N/A'): ?>
                                        The most frequently issued document is the 
                                        <strong><?php echo htmlspecialchars($most_issued_certificate); ?></strong>.
                                    <?php endif; ?>
                                    This reflects the common administrative needs and service demand within the community.
                                    Certificate issuance data helps streamline barangay services and identify frequently requested documents
                                    for process optimization.
                                </p>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Bootstrap JS for responsive features -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Your existing JavaScript code remains unchanged -->
    <script>
        // Global state to track if table is expanded
        let isTableExpanded = false;

        function toggleCertificateTable() {
            const tableBody = document.getElementById('certificateTableBody');
            const viewMoreBtn = document.getElementById('viewMoreBtn');
            const btnText = viewMoreBtn.querySelector('.btn-text');
            const btnIcon = viewMoreBtn.querySelector('i');

            if (!isTableExpanded) {
                // Expand: Add remaining certificate data
                const remainingData = <?php echo json_encode(array_slice($certificate_data, 5)); ?>;
                remainingData.forEach(row => {
                    const tr = document.createElement('tr');
                    tr.className = 'expanded-row';
                    tr.innerHTML = `
                        <td>${row.certificate_type}</td>
                        <td>${new Date(row.period + '-01').toLocaleDateString('en-US', { year: 'numeric', month: 'long' })}</td>
                        <td>${parseInt(row.total).toLocaleString()}</td>
                    `;
                    tableBody.appendChild(tr);
                });

                // Change button to "View Less"
                btnText.textContent = 'View Less';
                btnIcon.className = 'fas fa-chevron-up';
                isTableExpanded = true;
            } else {
                // Collapse: Remove expanded rows
                const expandedRows = tableBody.querySelectorAll('.expanded-row');
                expandedRows.forEach(row => row.remove());

                // Change button back to "View More"
                btnText.textContent = 'View More';
                btnIcon.className = 'fas fa-chevron-down';
                isTableExpanded = false;
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Gender and Society Distribution Chart
            const genderSocietyCtx = document.getElementById('genderSocietyChart')?.getContext('2d');
            if (genderSocietyCtx) {
                const genderSocietyLabels = <?php echo json_encode($gender_society_labels); ?>;
                const genderSocietyData = <?php echo json_encode($gender_society_data); ?>;
                
                if (genderSocietyLabels.length > 0 && genderSocietyLabels[0] !== 'No Gender/Society Data Collected') {
                    new Chart(genderSocietyCtx, {
                        type: 'bar',
                        data: {
                            labels: genderSocietyLabels,
                            datasets: [{
                                label: 'Number of Residents',
                                data: genderSocietyData,
                                backgroundColor: [
                                    '#8B5CF6', // Purple for Lesbian
                                    '#3B82F6', // Blue for Gay
                                    '#10B981', // Green for Bisexual
                                    '#EF4444', // Red for Transgender
                                    '#F59E0B', // Orange for Queer
                                    '#EC4899', // Pink for Others
                                    '#6B7280', // Gray for Not Specified
                                ].slice(0, genderSocietyLabels.length),
                                borderColor: [
                                    '#7C3AED',
                                    '#2563EB',
                                    '#059669',
                                    '#DC2626',
                                    '#D97706',
                                    '#DB2777',
                                    '#4B5563'
                                ].slice(0, genderSocietyLabels.length),
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                },
                                x: {
                                    ticks: {
                                        maxRotation: 45,
                                        minRotation: 45,
                                        callback: function(value, index) {
                                            // Truncate long labels
                                            const label = this.getLabelForValue(value);
                                            return label.length > 15 ? label.substring(0, 12) + '...' : label;
                                        }
                                    }
                                }
                            },
                            plugins: {
                                tooltip: {
                                    callbacks: {
                                        label: function(context) {
                                            const label = context.dataset.label || '';
                                            const value = context.parsed.y;
                                            const total = <?php echo $gender_society_total ?: 1; ?>;
                                            const percentage = (value / total) * 100;
                                            return `${label}: ${value} (${percentage.toFixed(1)}%)`;
                                        }
                                    }
                                }
                            }
                        }
                    });
                }
            }

            // Age Distribution Chart
            const ageCtx = document.getElementById('ageBracketChart')?.getContext('2d');
            if (ageCtx) {
                const ageLabels = <?php echo json_encode($age_labels); ?>;
                const ageData = <?php echo json_encode($age_data); ?>;
                
                if (ageLabels.length > 0) {
                    new Chart(ageCtx, {
                        type: 'bar',
                        data: {
                            labels: ageLabels,
                            datasets: [{
                                label: 'Number of Residents',
                                data: ageData,
                                backgroundColor: 'rgba(59, 130, 246, 0.6)',
                                borderColor: 'rgba(59, 130, 246, 1)',
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                },
                                x: {
                                    ticks: {
                                        maxRotation: 45,
                                        minRotation: 45
                                    }
                                }
                            }
                        }
                    });
                }
            }

            // Gender Distribution Chart
            const genderCtx = document.getElementById('genderChart').getContext('2d');
            new Chart(genderCtx, {
                type: 'pie',
                data: {
                    labels: ['Male', 'Female', 'Other/Unknown'],
                    datasets: [{
                        data: [<?php echo $male_count; ?>, <?php echo $female_count; ?>, <?php echo $other_gender; ?>],
                        backgroundColor: ['#3B82F6', '#EF4444', '#10B981']
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });

            // Educational Attainment Chart
            const educationCtx = document.getElementById('educationChart').getContext('2d');
            const educationLabels = <?php echo json_encode($education_labels); ?>;
            const educationData = <?php echo json_encode($education_data); ?>;
            
            if (educationLabels.length > 0) {
                new Chart(educationCtx, {
                    type: 'doughnut',
                    data: {
                        labels: educationLabels,
                        datasets: [{
                            data: educationData,
                            backgroundColor: ['#3B82F6', '#EF4444', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899', '#6B7280']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom'
                            }
                        }
                    }
                });
            }

            // Household Size Distribution Chart
            const householdSizeCtx = document.getElementById('householdSizeChart').getContext('2d');
            const householdSizeLabels = <?php echo json_encode($household_size_labels); ?>;
            const householdSizeData = <?php echo json_encode($household_size_data); ?>;
            
            new Chart(householdSizeCtx, {
                type: 'bar',
                data: {
                    labels: householdSizeLabels,
                    datasets: [{
                        label: 'Number of Households',
                        data: householdSizeData,
                        backgroundColor: 'rgba(34, 197, 94, 0.6)',
                        borderColor: 'rgba(34, 197, 94, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1
                            }
                        }
                    }
                }
            });

            // Occupation Distribution Chart
            const occupationCtx = document.getElementById('occupationChart').getContext('2d');
            const occupationLabels = <?php echo json_encode($occupation_labels); ?>;
            const occupationData = <?php echo json_encode($occupation_data); ?>;
            
            if (occupationLabels.length > 0) {
                new Chart(occupationCtx, {
                    type: 'bar',
                    data: {
                        labels: occupationLabels,
                        datasets: [{
                            label: 'Number of Residents',
                            data: occupationData,
                            backgroundColor: '#3B82F6',
                            borderColor: '#2563EB',
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        indexAxis: 'y',
                        scales: {
                            x: {
                                beginAtZero: true,
                                ticks: {
                                    stepSize: 1
                                }
                            }
                        }
                    }
                });
            }

            // Vulnerable Summary Chart
            const vulnerableSummaryCtx = document.getElementById('vulnerableSummaryChart')?.getContext('2d');
            if (vulnerableSummaryCtx) {
                const vulnerableSummaryLabels = <?php echo json_encode($vulnerable_summary_labels); ?>;
                const vulnerableSummaryData = <?php echo json_encode($vulnerable_summary_data); ?>;
                
                if (vulnerableSummaryData.some(value => value > 0)) {
                    new Chart(vulnerableSummaryCtx, {
                        type: 'bar',
                        data: {
                            labels: vulnerableSummaryLabels,
                            datasets: [{
                                label: 'Number of Persons',
                                data: vulnerableSummaryData,
                                backgroundColor: ['#3B82F6', '#EF4444', '#F59E0B'],
                                borderColor: ['#2563EB', '#DC2626', '#D97706'],
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                y: {
                                    beginAtZero: true
                                }
                            }
                        }
                    });
                }
            }

            // Age Vulnerable Chart
            const ageVulnerableCtx = document.getElementById('ageVulnerableChart')?.getContext('2d');
            if (ageVulnerableCtx) {
                const ageVulnerableLabels = <?php echo json_encode($vulnerable_age_labels); ?>;
                const ageVulnerableData = <?php echo json_encode($vulnerable_age_data); ?>;
                
                if (ageVulnerableLabels.length > 0) {
                    new Chart(ageVulnerableCtx, {
                        type: 'pie',
                        data: {
                            labels: ageVulnerableLabels,
                            datasets: [{
                                data: ageVulnerableData,
                                backgroundColor: ['#8B5CF6', '#3B82F6', '#10B981', '#F59E0B']
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'bottom'
                                }
                            }
                        }
                    });
                }
            }

            // Health Risk Chart
            const healthRiskCtx = document.getElementById('healthRiskChart')?.getContext('2d');
            if (healthRiskCtx) {
                const healthRiskLabels = <?php echo json_encode($health_risk_labels); ?>;
                const healthRiskData = <?php echo json_encode($health_risk_data); ?>;
                
                if (healthRiskLabels.length > 0) {
                    new Chart(healthRiskCtx, {
                        type: 'horizontalBar',
                        data: {
                            labels: healthRiskLabels,
                            datasets: [{
                                label: 'Count',
                                data: healthRiskData,
                                backgroundColor: '#EF4444',
                                borderColor: '#DC2626',
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            indexAxis: 'y',
                            scales: {
                                x: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                }
                            }
                        }
                    });
                }
            }

            // Income Bracket Chart
            const incomeBracketCtx = document.getElementById('incomeBracketChart')?.getContext('2d');
            if (incomeBracketCtx) {
                const incomeBracketLabels = <?php echo json_encode($income_bracket_labels); ?>;
                const incomeBracketData = <?php echo json_encode($income_bracket_data); ?>;
                
                if (incomeBracketLabels.length > 0) {
                    new Chart(incomeBracketCtx, {
                        type: 'bar',
                        data: {
                            labels: incomeBracketLabels,
                            datasets: [{
                                label: 'Number of Households',
                                data: incomeBracketData,
                                backgroundColor: 'rgba(139, 92, 246, 0.6)',
                                borderColor: 'rgba(139, 92, 246, 1)',
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                }
                            }
                        }
                    });
                }
            }

            // Animal Type Distribution Chart
            const animalTypeCtx = document.getElementById('animalTypeChart')?.getContext('2d');
            if (animalTypeCtx) {
                const animalTypeLabels = <?php echo json_encode($animal_type_labels); ?>;
                const animalTypeData = <?php echo json_encode($animal_type_data); ?>;
                
                if (animalTypeLabels.length > 0) {
                    new Chart(animalTypeCtx, {
                        type: 'bar',
                        data: {
                            labels: animalTypeLabels,
                            datasets: [{
                                label: 'Number of Animals',
                                data: animalTypeData,
                                backgroundColor: [
                                    '#3B82F6', '#EF4444', '#10B981', '#F59E0B', '#8B5CF6',
                                    '#EC4899', '#14B8A6', '#84CC16', '#F97316', '#6366F1'
                                ].slice(0, animalTypeLabels.length),
                                borderColor: [
                                    '#2563EB', '#DC2626', '#059669', '#D97706', '#7C3AED',
                                    '#DB2777', '#0D9488', '#65A30D', '#EA580C', '#4F46E5'
                                ].slice(0, animalTypeLabels.length),
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        stepSize: 1
                                    }
                                },
                                x: {
                                    ticks: {
                                        maxRotation: 45,
                                        minRotation: 45,
                                        callback: function(value, index) {
                                            const label = this.getLabelForValue(value);
                                            return label.length > 12 ? label.substring(0, 10) + '...' : label;
                                        }
                                    }
                                }
                            }
                        }
                    });
                }
            }

            // Animal Gender Distribution Chart
            const animalGenderCtx = document.getElementById('animalGenderChart')?.getContext('2d');
            if (animalGenderCtx) {
                const animalGenderLabels = <?php echo json_encode($animal_gender_labels); ?>;
                const animalGenderData = <?php echo json_encode($animal_gender_data); ?>;
                
                if (animalGenderLabels.length > 0) {
                    new Chart(animalGenderCtx, {
                        type: 'doughnut',
                        data: {
                            labels: animalGenderLabels,
                            datasets: [{
                                data: animalGenderData,
                                backgroundColor: ['#3B82F6', '#EC4899'],
                                borderColor: ['#2563EB', '#DB2777'],
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'bottom'
                                },
                                tooltip: {
                                    callbacks: {
                                        label: function(context) {
                                            const label = context.label || '';
                                            const value = context.raw || 0;
                                            const total = <?php echo $total_animals ?: 1; ?>;
                                            const percentage = (value / total) * 100;
                                            return `${label}: ${value} (${percentage.toFixed(1)}%)`;
                                        }
                                    }
                                }
                            }
                        }
                    });
                }
            }

            // Animal Vaccination Status Chart
            const animalVaccinationCtx = document.getElementById('animalVaccinationChart')?.getContext('2d');
            if (animalVaccinationCtx) {
                const animalVaccinationLabels = <?php echo json_encode($animal_vaccination_labels); ?>;
                const animalVaccinationData = <?php echo json_encode($animal_vaccination_data); ?>;
                
                if (animalVaccinationLabels.length > 0) {
                    new Chart(animalVaccinationCtx, {
                        type: 'pie',
                        data: {
                            labels: animalVaccinationLabels,
                            datasets: [{
                                data: animalVaccinationData,
                                backgroundColor: ['#10B981', '#EF4444'],
                                borderColor: ['#059669', '#DC2626'],
                                borderWidth: 1
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'bottom'
                                },
                                tooltip: {
                                    callbacks: {
                                        label: function(context) {
                                            const label = context.label || '';
                                            const value = context.raw || 0;
                                            const total = <?php echo $total_animals ?: 1; ?>;
                                            const percentage = (value / total) * 100;
                                            return `${label}: ${value} (${percentage.toFixed(1)}%)`;
                                        }
                                    }
                                }
                            }
                        }
                    });
                }
            }
        });
    </script>
</body>
</html>