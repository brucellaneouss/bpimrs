<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'barangay') {
    header('Location: ../login.php');
    exit;
}
require_once '../includes/config.php';

$conn = getDBConnection();

$barangay_id = (int) ($_GET['barangay_id'] ?? $_SESSION['barangay_id']);
$resident_id = (int) ($_GET['resident_id'] ?? 0);

// Fetch resident details including occupation from residents table
$stmt = $conn->prepare("SELECT firstname, middlename, lastname, birthdate, occupation, household_id FROM residents WHERE id = ? AND barangay_id = ?");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}

// Fetch monthly_income from household if household_id present
$monthly_income = 'N/A';
if (!empty($resident['household_id'])) {
    $stmt = $conn->prepare("SELECT monthly_income FROM households WHERE id = ?");
    $stmt->bind_param("i", $resident['household_id']);
    $stmt->execute();
    $household_data = $stmt->get_result()->fetch_assoc();
    if ($household_data && isset($household_data['monthly_income'])) {
        $monthly_income = $household_data['monthly_income'];
    }
}

// Get barangay and municipality info
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$location = $stmt->get_result()->fetch_assoc();

// Calculate age
$birthdate = new DateTime($resident['birthdate']);
$today = new DateTime();
$age = $today->diff($birthdate)->y;

// Defaults for certificate fields
$prepared_by = $_POST['prepared_by'] ?? "Barangay Secretary";
$approved_by = $_POST['approved_by'] ?? "Punong Barangay";
$or_number = $_POST['or_number'] ?? "";
$issue_date = $_POST['issue_date'] ?? date('F j, Y');
$amount_paid = $_POST['amount_paid'] ?? "Php 130.00";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_certificate'])) {
    $prepared_by = $_POST['prepared_by'];
    $approved_by = $_POST['approved_by'];
    $or_number = $_POST['or_number'];
    $issue_date = $_POST['issue_date'];
    $amount_paid = $_POST['amount_paid'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Certificate of Attestation - <?php echo htmlspecialchars($resident['firstname'] . ' ' . $resident['lastname']); ?> - Biliran Provincial Information Management and Reporting System</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<link rel="stylesheet" href="../css/style.css" />
<style>
    body {
        font-family: 'Poppins', sans-serif;
        background-color: #E9EEF5;
        margin: 0;
        padding: 0;
        min-height: 100vh;
        display: flex;
    }
    .sidebar {
        width: 250px;
        background: rgba(255, 255, 255, 0.8);
        backdrop-filter: blur(10px);
        border-right: 1px solid rgba(0,0,0,0.1);
        box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        display: flex;
        flex-direction: column;
    }
    .sidebar .logo {
        padding: 10px 0;
        text-align: center;
        border-bottom: 1px solid rgba(0,0,0,0.1);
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
        box-shadow: inset 0 0 10px rgba(59,130,246,0.2);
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
        padding: 30px;
        overflow-y: auto;
        display: flex;
        flex-direction: column;
        background: white;
        border-radius: 20px;
        box-shadow: 0 8px 32px rgba(0,0,0,0.1);
        max-width: 900px;
        margin: 30px auto;
    }
    .title-section {
        text-align: center;
        font-weight: 700;
        font-size: 20px;
        margin-bottom: 25px;
    }
    .certificate-header div {
        text-align: center;
        font-weight: 600;
        font-size: 16px;
    }
    .certificate-title {
        font-size: 24px;
        font-weight: 700;
        margin: 25px 0;
        text-decoration: underline;
        text-align: center;
    }
    .certificate-body p {
        font-size: 16px;
        line-height: 1.7;
        text-align: justify;
        text-indent: 50px;
        margin-bottom: 20px;
    }
    .issuance-details {
        font-size: 16px;
        margin: 20px 0;
    }
    .signatures {
        display: flex;
        justify-content: space-between;
        margin-top: 60px;
        font-size: 16px;
    }
    .signature-block {
        width: 30%;
        text-align: center;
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
    .signature-line {
        border-top: 1px solid #000;
        margin-top: 80px;
    }
    .client-declaration {
        margin-top: 40px;
        font-size: 14px;
        font-style: italic;
        color: #444;
        border-top: 1px solid #ccc;
        padding-top: 15px;
        text-align: justify;
        line-height: 1.6;
    }
    .actions {
        margin-top: 30px;
        display: flex;
        gap: 20px;
        justify-content: center;
    }
    .btn, .btn-secondary {
        padding: 12px 24px;
        font-size: 14px;
        font-weight: 600;
        border-radius: 12px;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
        text-align: center;
        border: none;
    }
    .btn {
        background: #3B82F6;
        color: white;
    }
    .btn:hover {
        background: #2563EB;
        box-shadow: 0 4px 12px rgba(59,130,246,0.3);
    }
    .btn-secondary {
        background: #10B981;
        color: white;
    }
    .btn-secondary:hover {
        background: #059669;
    }
    @media print {
        body {
            background: white;
            margin: 0;
            padding: 0;
        }
        .actions, .sidebar {
            display: none;
        }
        .main-content {
            box-shadow: none;
            margin: 0;
            border-radius: 0;
            padding: 0;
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
</style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <img src="../images/bpimrs-logo.png" alt="BPIMRS Logo" />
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
    <div class="main-content" role="main">
        <form method="POST" id="certificateForm">
            <input type="hidden" name="update_certificate" value="1">
            <div class="certificate">
                <div class="certificate-header">
            <div>Republic of the Philippines</div>
            <div>Province of Biliran</div>
            <div>Municipality of <?php echo htmlspecialchars($location['municipality_name']); ?></div>
            <div>Barangay <?php echo htmlspecialchars($location['barangay_name']); ?></div>
            <div><strong>-6560-</strong></div>
            <div style="margin-top: 15px; font-weight: bold;">OFFICE OF THE PUNONG BARANGAY</div>
        </div>
        <div class="certificate-title">
            CERTIFICATE OF ATTESTATION
        </div>
        <div class="certificate-body">
        <p>This is to certify that <strong><?php echo htmlspecialchars($resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']); ?></strong>, <strong><?php echo $age; ?></strong> years old, residing at Barangay <strong><?php echo htmlspecialchars($location['barangay_name']); ?></strong>, Municipality of <strong><?php echo htmlspecialchars($location['municipality_name']); ?></strong>, Biliran, is currently working as <strong><?php echo htmlspecialchars($resident['occupation']); ?></strong> earning Php <strong><?php echo htmlspecialchars($monthly_income); ?></strong> per month.</p>
        <p>Based on socio-economic assessment, the client faces financial challenges due to the recent inflation and increased household expenses, affecting their economic stability.</p>
        </div>
        <div class="issuance-details">
            Issuance Date: <?php echo date('F j, Y', strtotime($issue_date)); ?><br />
            Place Issued: Barangay <?php echo htmlspecialchars($location['barangay_name'] . ', ' . $location['municipality_name'] . ', Biliran Province, Philippines'); ?>
        </div>
        <div class="signatures">
            <div class="signature-block">
                <div>Prepared by:</div>
                <div>
                    <input type="text" name="prepared_by" value="<?php echo htmlspecialchars($prepared_by); ?>" class="signature-input" placeholder="Barangay Secretary">
                </div>
                <div style="margin-top: 5px;">Barangay Secretary</div>
            </div>
            <div class="signature-block">
                <div>Approved by:</div>
                <div>
                    <input type="text" name="approved_by" value="<?php echo htmlspecialchars($approved_by); ?>" class="signature-input" placeholder="Punong Barangay">
                </div>
                <div style="margin-top: 5px;">Punong Barangay</div>
            </div>
            <div class="signature-block">
                Client's Signature
                <div class="signature-line"></div>
                <div style="margin-top:8px; font-size: small;">I hereby declare that the above information is true and correct to the best of my knowledge and belief.</div>
            </div>
        </div>
        <div class="certificate-footer" style="margin-top: 50px; font-size: 14px; font-weight: 600;">
            Official Receipt Number: <?php echo htmlspecialchars($or_number); ?><br />
            Amount Paid: <?php echo htmlspecialchars($amount_paid); ?><br />
            Issued At: Barangay Calumpang
        </div>
        <div class="client-declaration">
            I hereby declare that the above information is true and correct to the best of my knowledge and belief. I understand that providing false information may result in penalties or legal actions.
        </div>
        <div class="actions no-print">
            <a href="resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="btn btn-secondary" role="button">Back to Profile</a>
            <button onclick="printCertificate()" class="btn" type="button">Print Certificate</button>
        </div>
    </div>

    <script>
function printCertificate() {
    // Prepare data to send
    const data = new FormData();
    data.append('resident_id', <?php echo $resident_id; ?>);
    data.append('certificate_type', 'Certificate of Attestation');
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
