<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'barangay') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

$barangay_id = (int) ($_GET['barangay_id'] ?? $_SESSION['barangay_id']);
$resident_id = (int) $_GET['resident_id'];

// Get resident details
$stmt = $conn->prepare("SELECT * FROM residents WHERE id = ? AND barangay_id = ?");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}

// Get barangay and municipality info
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$location = $stmt->get_result()->fetch_assoc();

// Get household income for the resident
$household_income = 0;
if ($resident['household_id']) {
    $stmt = $conn->prepare("SELECT monthly_income FROM households WHERE id = ?");
    $stmt->bind_param("i", $resident['household_id']);
    $stmt->execute();
    $household = $stmt->get_result()->fetch_assoc();
    $household_income = $household['monthly_income'] ?? 0;
}

// Get barangay's total household income statistics
$result = $conn->query("
    SELECT COALESCE(SUM(monthly_income), 0) AS total_income,
           COUNT(*) AS household_count
    FROM households
    WHERE barangay_id = $barangay_id
");
$income_stats = $result->fetch_assoc();
$total_income = $income_stats['total_income'];
$household_count = $income_stats['household_count'];
$average_income = $household_count > 0 ? $total_income / $household_count : 0;

// Default values for editable fields
$prepared_by = $_POST['prepared_by'] ?? "Barangay Secretary";
$approved_by = $_POST['approved_by'] ?? "Punong Barangay";
$or_number = $_POST['or_number'] ?? "";
$issue_date = $_POST['issue_date'] ?? date('F j, Y');
$amount_paid = $_POST['amount'] ?? "";
$current_day = date('j');
$current_month = date('F');
$current_year = date('Y');
$place_issued = $location['barangay_name'] . ', ' . $location['municipality_name'] . ', Biliran';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate of Indigency - <?php echo $resident['firstname'] . ' ' . $resident['lastname']; ?> - Biliran Provincial Information Management and Reporting System</title>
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
        .form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .form input, .form select {
            width: 100%;
            padding: 12px;
            border: 1px solid rgba(0, 0, 0, 0.1);
            border-radius: 12px;
            font-size: 14px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }
        .form input:focus, .form select:focus {
            outline: none;
            border-color: #3B82F6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        .form button {
            grid-column: 1 / -1;
            padding: 12px 24px;
            background: #3B82F6;
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .form button:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }
        .certificate {
            max-width: 21cm;
            margin: 20px auto;
            padding: 20px;
            border: 2px solid #000;
            background: white;
            font-family: 'Times New Roman', serif;
            line-height: 1.5;
        }
        .certificate-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .certificate-title {
            font-size: 18pt;
            font-weight: bold;
            margin: 20px 0;
            text-decoration: underline;
            text-align: center;
        }
        .certificate-body {
            text-align: justify;
            margin: 30px 0;
            line-height: 1.8;
            text-indent: 50px;
        }
        .certificate-signatures {
            margin-top: 50px;
            display: flex;
            justify-content: space-between;
        }
        .signature-block {
            width: 45%;
            text-align: center;
        }
        .signature-line {
            margin-top: 20px;
            padding-top: 5px;
        }
        .signature-input {
            width: 100%;
            border: none;
            border-bottom: 1px solid black;
            background: transparent;
            text-align: center;
            font-family: 'Times New Roman', serif;
            font-size: 14px;
            padding: 5px;
            margin-top: 20px;
        }
        .signature-input:focus {
            outline: none;
        }
        .inline-input {
            border: none;
            border-bottom: 1px solid #333;
            background: transparent;
            font-family: 'Poppins', sans-serif;
            font-size: 16px;
            color: #333;
            padding: 2px 4px;
            width: auto;
            min-width: 100px;
            display: inline-block;
            margin-left: 5px;
        }
        .inline-input:focus {
            outline: none;
            border-bottom-color: #3B82F6;
        }
        .certificate-footer {
            margin-top: 30px;
            text-align: center;
            font-size: 10pt;
            font-weight: bold;
        }
        .actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 20px;
        }
        .btn {
            padding: 12px 24px;
            background: #3B82F6;
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }
        .btn:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }
        .btn-secondary {
            background: #10B981;
        }
        .btn-secondary:hover {
            background: #059669;
        }
        @media print {
            @page {
                size: A4;
                margin: 1cm;
            }
            /* Hide all non-certificate elements */
            .sidebar,
            .top-bar,
            .form,
            .actions,
            .content.no-print {
                display: none !important;
            }
            body {
                font-family: 'Times New Roman', serif;
                font-size: 12pt;
                line-height: 1.5;
                background: white !important;
                margin: 0;
                padding: 0;
                display: block !important;
                height: auto !important;
                overflow: visible !important;
            }
            .certificate {
                max-width: none;
                margin: 0;
                padding: 20px;
                border: 2px solid #000;
                background: white;
                width: calc(100% - 40px);
                height: auto;
                box-shadow: none;
                border-radius: 0;
            }
            .certificate-header {
                text-align: center;
                margin-bottom: 30px;
            }
            .certificate-header div {
                margin: 5px 0;
                font-size: 12pt;
            }
            .certificate-title {
                font-size: 16pt;
                font-weight: bold;
                margin: 20px 0;
                text-decoration: underline;
                text-align: center;
            }
            .certificate-body {
                text-align: justify;
                margin: 30px 0;
                line-height: 1.8;
                text-indent: 50px;
                font-size: 12pt;
            }
            .certificate-body p {
                margin-bottom: 15px;
            }
            .certificate-signatures {
                margin-top: 60px;
                display: flex;
                justify-content: space-between;
            }
            .signature-block {
                width: 45%;
                text-align: center;
            }
            .signature-line {
                border-top: 1px solid black;
                margin-top: 50px;
                padding-top: 5px;
                font-size: 11pt;
            }
            .signature-input {
                display: none !important;
            }
            .signature-input::after {
                content: attr(value);
                display: block;
                text-align: center;
                font-family: 'Times New Roman', serif;
                font-size: 11pt;
                margin-top: 50px;
                border-top: 1px solid black;
                padding-top: 5px;
            }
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
            .form {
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
            <a href="dashboard.php?barangay_id=<?php echo $barangay_id; ?>">
                <i class="fas fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
            <a href="residents.php?barangay_id=<?php echo $barangay_id; ?>">
                <i class="fas fa-users"></i>
                <span>Residents</span>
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
                <h1>Certificate of Indigency</h1>
                <p><?php echo $resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']; ?></p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>
        <div class="content">

            <?php
            if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_certificate'])) {
                $prepared_by = $_POST['prepared_by'];
                $approved_by = $_POST['approved_by'];
                $or_number = $_POST['or_number'];
                $issue_date = $_POST['issue_date'];
                $amount_paid = $_POST['amount'];
            }
            ?>

            <div class="card certificate">
                    <div class="certificate-header">
                        <div>Republic of the Philippines</div>
                        <div>Province of Biliran</div>
                        <div>Municipality of <?php echo htmlspecialchars($location['municipality_name']); ?></div>
                        <div>Barangay <?php echo htmlspecialchars($location['barangay_name']); ?></div>
                        <div style="margin-top: 20px; font-weight: bold;">OFFICE OF THE PUNONG BARANGAY</div>
                    </div>

                    <div class="certificate-title">
                        BARANGAY CERTIFICATE OF INDIGENCY
                    </div>

                    <div class="certificate-body">
                        <p style="text-align: center; margin-bottom: 20px; font-weight: bold;">TO WHOM IT MAY CONCERN:</p>

                        <p>THIS IS TO CERTIFY that <strong><?php echo htmlspecialchars($resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']); ?></strong>, <?php echo strtolower($resident['sex']); ?>, <?php echo htmlspecialchars($resident['civil_status'] ?? 'Single'); ?>, of legal age and belongs to the indigent bona fide resident of this barangay with an income of <strong>Php <?php echo number_format($household_income, 2); ?></strong> derived from seasonal daily wages. The declared income is below the Regional Poverty Threshold of Biliran Province set at <strong>Php <?php echo number_format($average_income, 2); ?></strong> as determined by the National Economic Development Authority (NEDA). <br> <br><h4>     <h4>This CERTIFICATION is issued upon request of the above-named person for any legal purpose it may serve her best, given this <strong><?php echo $current_day; ?></strong> of <strong><?php echo $current_month; ?></strong>, <strong><?php echo $current_year; ?></strong>.</p>
                    </div>

                    <div class="certificate-signatures">
                        <div class="signature-block">
                            <div>Prepared by:</div>
                            <div class="signature-line">
                                <input type="text" name="prepared_by" value="<?php echo htmlspecialchars($prepared_by); ?>" class="signature-input" placeholder="Barangay Secretary">
                            </div>
                            <div style="margin-top: 5px;">Barangay Secretary</div>
                        </div>
                        <div class="signature-block">
                            <div>Approved by:</div>
                            <div class="signature-line">
                                <input type="text" name="approved_by" value="<?php echo htmlspecialchars($approved_by); ?>" class="signature-input" placeholder="Punong Barangay">
                            </div>
                            <div style="margin-top: 5px;">Punong Barangay</div>
                        </div>
                    </div>

                    <div class="certificate-footer">
                        Not valid without Official Seal
                    </div>
                </div>

                <div class="actions no-print">
                    <a href="resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="btn btn-secondary">Back to Profile</a>
                    <button onclick="printCertificate()" class="btn">Print Certificate</button>
                </div>
            </div>
        </div>
    </div>

    <script>
function printCertificate() {
    // Prepare data to send
    const data = new FormData();
    data.append('resident_id', <?php echo $resident_id; ?>);
    data.append('certificate_type', 'Certificate of Indigency');
    data.append('barangay', '<?php echo htmlspecialchars($location['barangay_name']); ?>');
    data.append('municipality', '<?php echo htmlspecialchars($location['municipality_name']); ?>');

    // Send AJAX request to record issuance
    fetch('record_certificate.php', {
        method: 'POST',
        body: data
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            // After recording in DB, print the certificate
            window.print();
        } else {
            alert('Error recording certificate issuance: ' + result.message);
        }
    })
    .catch(error => {
        alert('Error: ' + error);
    });
}
</script>
</body>
</html>
