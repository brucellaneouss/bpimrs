<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'household_encoder') {
    header('Location: ../login.php');
    exit;
}

$barangay_id = $_SESSION['barangay_id'];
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

// Population prediction for barangay
$current_month = date('Y-m');
$total_residents = $conn->query("SELECT COUNT(*) as count FROM residents WHERE barangay_id = $barangay_id")->fetch_assoc()['count'];
$new_residents_this_month = $conn->query("SELECT COUNT(*) as count FROM residents WHERE barangay_id = $barangay_id AND DATE_FORMAT(created_at, '%Y-%m') = '$current_month'")->fetch_assoc()['count'];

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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Household Encoder Dashboard - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Inline styles from admin/dashboard.php for consistent design */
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
            <img src="../images/bpimrs-logo.png" alt="BPIMRS Logo" />
        </div>
        <nav>
            <a href="dashboard.php" class="active">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="household_profile.php">
                <i class="fas fa-users"></i>
                <span>Household Profile</span>
            </a>
            <a href="add_resident.php">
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
                <h1>Household Encoder Dashboard</h1>
                <p><?php echo $barangay_name; ?> (<?php echo $municipality_name; ?>)</p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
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
            </div>
            <div class="right-section">
                <div class="activity-list">
                    <h3>Reports</h3>
                    <div class="activity-item">
                        <i class="fas fa-user-plus"></i>
                        <div class="text">
                            <div class="title">New Resident Added</div>
                            <div class="subtitle">Household Records</div>
                        </div>
                        <div class="time">2h ago</div>
                    </div>
                    <div class="activity-item">
                        <i class="fas fa-file-alt"></i>
                        <div class="text">
                            <div class="title">Household Created</div>
                            <div class="subtitle">Family Grouping</div>
                        </div>
                        <div class="time">1d ago</div>
                    </div>
                    <div class="activity-item">
                        <i class="fas fa-chart-line"></i>
                        <div class="text">
                            <div class="title">Population Updated</div>
                            <div class="subtitle">Monthly Statistics</div>
                        </div>
                        <div class="time">3d ago</div>
                    </div>
                    <div class="activity-item">
                        <i class="fas fa-users"></i>
                        <div class="text">
                            <div class="title">Resident Profile Updated</div>
                            <div class="subtitle">Personal Information</div>
                        </div>
                        <div class="time">1w ago</div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const profileIcon = document.getElementById('profile-icon');
            const dropdownMenu = document.querySelector('.dropdown-menu');

            // Toggle dropdown on profile icon click
            if (profileIcon) {
                profileIcon.addEventListener('click', function(e) {
                    e.stopPropagation();
                    if (dropdownMenu) {
                        dropdownMenu.style.display = dropdownMenu.style.display === 'block' ? 'none' : 'block';
                    }
                });
            }

            // Close dropdown when clicking outside
            document.addEventListener('click', function(e) {
                if (profileIcon && dropdownMenu && !profileIcon.contains(e.target) && !dropdownMenu.contains(e.target)) {
                    dropdownMenu.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>
