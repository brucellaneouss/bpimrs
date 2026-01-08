<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

$barangay_id = isset($_GET['barangay_id']) ? (int)$_GET['barangay_id'] : null;
if (!$barangay_id) {
    header('Location: view_barangay_data.php');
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

// Population prediction for barangay
$current_month = date('Y-m');
$total_residents = $conn->query("SELECT COUNT(*) as count FROM residents WHERE barangay_id = $barangay_id")->fetch_assoc()['count'];
$new_residents_this_month = $conn->query("SELECT COUNT(*) as count FROM residents WHERE barangay_id = $barangay_id AND DATE_FORMAT(created_at, '%Y-%m') = '$current_month'")->fetch_assoc()['count'];

// Household statistics
$total_households = $conn->query("SELECT COUNT(*) as count FROM households WHERE barangay_id = $barangay_id")->fetch_assoc()['count'];
$average_household_size = $total_households > 0 ? round($total_residents / $total_households, 2) : 0;

// Household size distribution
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
        WHERE h.barangay_id = $barangay_id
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
while ($row = $household_size_result->fetch_assoc()) {
    $household_size_labels[] = $row['size_category'];
    $household_size_data[] = $row['count'];
}

// Get monthly resident additions for the past 12 months for this barangay
$monthly_data = [];
for ($i = 11; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $count = $conn->query("SELECT COUNT(*) as count FROM residents WHERE barangay_id = $barangay_id AND DATE_FORMAT(created_at, '%Y-%m') = '$month'")->fetch_assoc()['count'];
    $monthly_data[] = [
        'month' => $month,
        'count' => $count
    ];
}

// Population prediction logic (PHP fallback)
$prediction_data = null;

// Try Python first if shell_exec is available
if (function_exists('shell_exec')) {
    $input_json = json_encode([
        'current_population' => $total_residents,
        'new_residents_this_month' => $new_residents_this_month
    ]);

    $python_script = __DIR__ . '/../python_scripts/predict_population.py';
    $command = "python \"$python_script\"";
    $output = shell_exec("echo '$input_json' | $command");

    if ($output) {
        $prediction_data = json_decode($output, true);
    }
}

// Fallback to PHP implementation if Python fails or shell_exec disabled
if (!$prediction_data || isset($prediction_data['error'])) {
    // Simple population prediction logic in PHP
    $current_population = $total_residents;
    $new_residents_this_month = $new_residents_this_month;

    // Calculate monthly growth rate
    $monthly_growth_rate = ($current_population > 0) ? ($new_residents_this_month / $current_population) : 0;

    // Convert to annual growth rate
    $annual_growth_rate = $monthly_growth_rate * 12;

    // Apply conservative bounds (3-5%)
    $adjusted_growth_rate = max($annual_growth_rate, 0.03); // Minimum 3%
    $adjusted_growth_rate = min($adjusted_growth_rate, 0.05); // Maximum 5%

    // Calculate projected population
    $projected_population = (int)($current_population * (1 + $adjusted_growth_rate));
    $additional_residents = $projected_population - $current_population;

    $prediction_data = [
        "current_population" => $current_population,
        "new_residents_this_month" => $new_residents_this_month,
        "monthly_growth_rate" => round($monthly_growth_rate * 100, 2),
        "annual_growth_rate" => round($adjusted_growth_rate * 100, 2),
        "projected_population" => $projected_population,
        "additional_residents" => $additional_residents,
        "prediction_year" => "next_year",
        "method" => "php_fallback"
    ];
}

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
        END AS age_bracket,
        COUNT(*) AS count
    FROM residents
    WHERE barangay_id = $barangay_id
    GROUP BY age_bracket
    ORDER BY FIELD(age_bracket,
        'Infant', 'Toddler', 'Child', 'Teen',
        'Adult', 'Middle Age Adult', 'Senior Adult'
    )
");

$age_labels = [];
$age_data = [];
while ($row = $age_brackets->fetch_assoc()) {
    $age_labels[] = $row['age_bracket'];
    $age_data[] = $row['count'];
}

$age_labels_json = json_encode($age_labels);
$age_data_json = json_encode($age_data);

// Educational Attainment
$education_result = $conn->query("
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
    WHERE barangay_id = $barangay_id AND educational_attainment IS NOT NULL
    GROUP BY education_category
    ORDER BY FIELD(education_category,
        'No Formal Education', 'Elementary', 'High School', 'Vocational', 'College', 'Other'
    )
");

$education_labels = [];
$education_data = [];
while ($row = $education_result->fetch_assoc()) {
    $education_labels[] = $row['education_category'];
    $education_data[] = $row['count'];
}

// Gender Distribution
$male_count = $conn->query("SELECT COUNT(*) as count FROM residents WHERE barangay_id = $barangay_id AND sex = 'Male'")->fetch_assoc()['count'];
$female_count = $conn->query("SELECT COUNT(*) as count FROM residents WHERE barangay_id = $barangay_id AND sex = 'Female'")->fetch_assoc()['count'];

// Fetch total household monthly income for this barangay
$result = $conn->query("
    SELECT COALESCE(SUM(monthly_income), 0) AS total_income
    FROM households
    WHERE barangay_id = $barangay_id
");

$household_income = 0; // default
if ($result) {
    $household_income = $result->fetch_assoc()['total_income'];
}

// Fetch occupation data
$occupation_result = $conn->query("
    SELECT occupation, COUNT(*) as count
    FROM residents
    WHERE barangay_id = $barangay_id AND occupation IS NOT NULL AND occupation != ''
    GROUP BY occupation
    ORDER BY count DESC
");

$occupation_labels = [];
$occupation_data = [];
while ($row = $occupation_result->fetch_assoc()) {
    $occupation_labels[] = $row['occupation'];
    $occupation_data[] = $row['count'];
}

// Fetch certificate issuance data for the last 12 months
$certificate_result = $conn->query("
    SELECT
        ci.certificate_type,
        COUNT(*) AS total,
        DATE_FORMAT(ci.issued_at, '%Y-%m') AS period
    FROM certificate_issuances ci
    INNER JOIN residents r ON ci.resident_id = r.id
    WHERE r.barangay_id = '$barangay_id'
    AND ci.issued_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY ci.certificate_type, period
    ORDER BY period DESC
");

$certificate_data = [];
while ($row = $certificate_result->fetch_assoc()) {
    $certificate_data[] = $row;
}

// Create preview data (first 5 entries)
$certificate_preview = array_slice($certificate_data, 0, 5);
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
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
        }
        .left-section {
            display: flex;
            flex-direction: column;
            gap: 30px;
        }
        .card {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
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
        .right-section {
            display: flex;
            flex-direction: column;
            gap: 30px;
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
            <a href="manage_users.php">
                <i class="fas fa-users"></i>
                <span>Users</span>
            </a>
            <a href="manage_municipalities.php">
                <i class="fas fa-city"></i>
                <span>Add Municipality and Barangay</span>
            </a>
            <a href="view_barangay_data.php" class="active">
                <i class="fas fa-home"></i>
                <span>View Barangays and Municipalities</span>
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
                <h1>Barangay Dashboard</h1>
                <p><?php echo htmlspecialchars($barangay_name); ?> (<?php echo htmlspecialchars($municipality_name); ?>)</p>
            </div>
            <div class="indicators">
                <a href="view_barangay_data.php" class="btn btn-secondary" style="padding: 8px 16px; font-size: 12px; margin-right: 10px;">Back to All</a>
                <a href="../profile.php" style="color: #666; text-decoration: none;"><i class="fas fa-user"></i></a>
            </div>
        </div>
        <div class="content">
            <div class="left-section">
                <div class="card">
                    <h3>Barangay Summary</h3>
                    <div class="stats-grid">
                        <div class="stat-item">
                            <div class="number"><?php echo number_format($prediction_data['current_population']); ?></div>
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
                            <div class="number"><?php echo number_format($prediction_data['new_residents_this_month']); ?></div>
                            <div class="label">New This Month</div>
                        </div>
                        <div class="stat-item">
                            <div class="number"><?php echo $prediction_data['annual_growth_rate']; ?>%</div>
                            <div class="label">Annual Growth</div>
                        </div>
                        <div class="stat-item">
                            <div class="number"><?php echo number_format($prediction_data['projected_population']); ?></div>
                            <div class="label">Projected Next Year</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <h3>Population Overview</h3>
                    <div class="stats-grid">
                        <div class="stat-item">
                            <div class="number"><?php echo $prediction_data['monthly_growth_rate']; ?>%</div>
                            <div class="label">Monthly Rate</div>
                        </div>
                        <div class="stat-item">
                            <div class="number"><?php echo number_format($prediction_data['additional_residents']); ?></div>
                            <div class="label">Additional Expected</div>
                        </div>
                        <div class="stat-item">
                            <div class="number"><?php echo number_format($prediction_data['current_population']); ?></div>
                            <div class="label">Current Population</div>
                        </div>
                        <div class="stat-item">
                            <div class="number"><?php echo number_format($prediction_data['projected_population']); ?></div>
                            <div class="label">Projected Population</div>
                        </div>
                    </div>
                </div>
                <div class="card">
                    <h3>Age Distribution</h3>
                    <canvas id="ageBracketChart"></canvas>
                </div>
                <div class="card">
                    <h3>Gender Distribution</h3>
                    <div class="chart-container">
                        <canvas id="genderChart" width="320" height="320"></canvas>
                    </div>
                </div>
                <div class="card">
                    <h3>Educational Attainment</h3>
                    <div class="chart-container">
                        <canvas id="educationChart" width="320" height="320"></canvas>
                    </div>
                </div>
                <div class="card">
                    <h3>Household Income Statistics</h3>
                    <div class="income-display">
                        <div class="income-label">Total Household Monthly Income:</div>
                        <div class="income-amount">Php <?php echo number_format($household_income, 2); ?></div>
                    </div>
                </div>
                <div class="card">
                    <h3>Household Size Distribution</h3>
                    <div class="chart-container">
                        <canvas id="householdSizeChart" width="400" height="200"></canvas>
                    </div>
                </div>
                <div class="card">
                    <h3>Occupation Distribution</h3>
                    <div class="chart-container">
                        <canvas id="occupationChart" width="400" height="200"></canvas>
                    </div>
                </div>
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
                                <?php foreach ($certificate_preview as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['certificate_type']); ?></td>
                                    <td><?php echo date("F Y", strtotime($row['period'] . "-01")); ?></td>
                                    <td><?php echo number_format($row['total']); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php if (count($certificate_data) > 5): ?>
                        <div class="view-more-container" style="text-align: center; margin-top: 15px; padding-top: 15px; border-top: 1px solid rgba(0, 0, 0, 0.05);">
                            <button class="view-more-btn" id="viewMoreBtn" onclick="toggleCertificateTable()">
                                <span class="btn-text">View More</span>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
            <div class="right-section">
                <div class="activity-list">
                    <h3>Reports</h3>
                    <div class="activity-item">
                        <i class="fas fa-user-plus"></i>
                        <div class="text">
                            <div class="title">New Resident Added</div>
                            <div class="subtitle">Barangay Records</div>
                        </div>
                        <div class="time">2h ago</div>
                    </div>
                    <div class="activity-item">
                        <i class="fas fa-file-alt"></i>
                        <div class="text">
                            <div class="title">Clearance Issued</div>
                            <div class="subtitle">Certificate of Residency</div>
                        </div>
                        <div class="time">1d ago</div>
                    </div>
                    <div class="activity-item">
                        <i class="fas fa-chart-line"></i>
                        <div class="text">
                            <div class="title">Report Generated</div>
                            <div class="subtitle">Monthly Population</div>
                        </div>
                        <div class="time">3d ago</div>
                    </div>
                    <div class="activity-item">
                        <i class="fas fa-users"></i>
                        <div class="text">
                            <div class="title">Resident Updated</div>
                            <div class="subtitle">Profile Information</div>
                        </div>
                        <div class="time">1w ago</div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script>
        // Global state to track if table is expanded
        let isTableExpanded = false;

        // Function to toggle certificate table view (defined globally)
        function toggleCertificateTable() {
            const tableBody = document.getElementById('certificateTableBody');
            const viewMoreBtn = document.getElementById('viewMoreBtn');
            const btnText = viewMoreBtn.querySelector('.btn-text');
            const btnIcon = viewMoreBtn.querySelector('i');

            if (!isTableExpanded) {
                // Expand: Add remaining certificate data (from index 5 onwards)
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
            // Age Bracket Distribution Chart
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
                            beginAtZero: true
                        }
                    }
                }
            });

            // Gender Distribution Chart
            const genderCtx = document.getElementById('genderChart').getContext('2d');
            new Chart(genderCtx, {
                type: 'pie',
                data: {
                    labels: ['Male', 'Female'],
                    datasets: [{
                        data: [<?php echo $male_count; ?>, <?php echo $female_count; ?>],
                        backgroundColor: ['#3B82F6', '#EF4444']
                    }]
                },
                options: {
                    responsive: false,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 20,
                                usePointStyle: true
                            }
                        }
                    }
                }
            });

            // Educational Attainment Chart
            const educationCtx = document.getElementById('educationChart').getContext('2d');
            new Chart(educationCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo json_encode($education_labels); ?>,
                    datasets: [{
                        data: <?php echo json_encode($education_data); ?>,
                        backgroundColor: ['#3B82F6', '#EF4444', '#10B981', '#F59E0B', '#8B5CF6', '#EC4899']
                    }]
                },
                options: {
                    responsive: false,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 20,
                                usePointStyle: true
                            }
                        }
                    }
                }
            });

            // Household Size Distribution Chart
            const householdSizeCtx = document.getElementById('householdSizeChart').getContext('2d');
            new Chart(householdSizeCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($household_size_labels); ?>,
                    datasets: [{
                        label: 'Number of Households',
                        data: <?php echo json_encode($household_size_data); ?>,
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
                    },
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });

            // Occupation Distribution Chart
            const occupationCtx = document.getElementById('occupationChart').getContext('2d');
            new Chart(occupationCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($occupation_labels); ?>,
                    datasets: [{
                        label: 'Number of Residents',
                        data: <?php echo json_encode($occupation_data); ?>,
                        backgroundColor: '#3B82F6',
                        borderColor: '#2563EB',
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
                    },
                    plugins: {
                        legend: {
                            display: false
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>
