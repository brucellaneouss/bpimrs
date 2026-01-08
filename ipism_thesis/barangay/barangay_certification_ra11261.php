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

// Fetch resident details including age and civil status and sex
$stmt = $conn->prepare("SELECT firstname, middlename, lastname, birthdate, sex, civil_status FROM residents WHERE id = ? AND barangay_id = ?");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}

// Fetch barangay and municipality names
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$location = $stmt->get_result()->fetch_assoc();

// Calculate age
$birthdate = new DateTime($resident['birthdate']);
$today = new DateTime();
$age = $today->diff($birthdate)->y;

// Full name
$full_name = $resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname'];

// Defaults for certificate
$or_number = $_POST['or_number'] ?? "";
$issue_date = $_POST['issue_date'] ?? date('F j, Y');
$amount_paid = $_POST['amount_paid'] ?? "";
$purpose = $_POST['purpose'] ?? "";
$prepared_by = $_POST['prepared_by'] ?? "Barangay Secretary";
$approved_by = $_POST['approved_by'] ?? "Punong Barangay";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_certificate'])) {
    $or_number = $_POST['or_number'];
    $issue_date = $_POST['issue_date'];
    $amount_paid = $_POST['amount_paid'];
    $purpose = $_POST['purpose'];
    $prepared_by = $_POST['prepared_by'];
    $approved_by = $_POST['approved_by'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Barangay Certification (RA 11261) - <?php echo htmlspecialchars($full_name); ?> - Biliran Provincial Information Management and Reporting System</title>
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
    .signature-line {
        border-top: 1px solid #000;
        margin-top: 80px;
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
        <div class="certificate-header">
            <div>Republic of the Philippines</div>
            <div>Municipality of Naval</div>
            <div>Province of Biliran</div>
            <div>Brgy. Calumpang</div>
            <div>-6560-</div>
            <div style="margin-top: 15px; font-weight: bold;">OFFICE OF THE PUNONG BARANGAY</div>
        </div>
        <div class="certificate-title">
            BARANGAY CERTIFICATION (First Time Job Seekers Assistance Act – RA 11261)
        </div>
        <div class="certificate-body">
            <p>Certify that <strong><?php echo htmlspecialchars($full_name); ?></strong>, <?php echo $age; ?> years old, <?php echo htmlspecialchars(ucfirst(strtolower($resident['sex']))); ?>, <?php echo htmlspecialchars($resident['civil_status']); ?>, a Filipino citizen and resident of Barangay <strong><?php echo htmlspecialchars($location['barangay_name']); ?></strong>, <strong><?php echo htmlspecialchars($location['municipality_name']); ?></strong>, Biliran, is personally known to have good moral character and is a law-abiding citizen.</p>
            <p>Certify that <strong><?php echo htmlspecialchars($full_name); ?></strong> is qualified to avail RA 11261 (First Time Job Seekers Assistance Act of 2019).</p>
            <p>The holder of this certification is hereby informed of his/her rights and duties under RA 11261, including the execution of an Oath in the presence of Barangay Officials.</p>
            <p>This certification is issued upon the request of the interested party for <input type="text" name="purpose" value="<?php echo htmlspecialchars($purpose); ?>" class="inline-input" placeholder="specific purpose"> or for whatever legal purpose it may serve them best.</p>
        </div>
        <div class="issuance-details">
            Date: <?php echo date('F j, Y', strtotime($issue_date)); ?><br/>
            Place Issued: Barangay <?php echo htmlspecialchars($location['barangay_name'] . ', ' . $location['municipality_name'] . ', Biliran'); ?>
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
    data.append('certificate_type', 'Barangay Certification (RA 11261)');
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
