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

// Fetch resident details and location info
$stmt = $conn->prepare("SELECT r.firstname, r.middlename, r.lastname, r.birthdate, r.sex, r.civil_status,
    b.name as barangay_name, m.name as municipality_name 
    FROM residents r 
    JOIN barangays b ON r.barangay_id = b.id
    JOIN municipalities m ON b.municipality_id = m.id
    WHERE r.id = ? AND r.barangay_id = ?");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}

$full_name = trim($resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']);
$birthdate = new DateTime($resident['birthdate']);
$today = new DateTime();
$age = $today->diff($birthdate)->y;

$sex = ucfirst(strtolower($resident['sex']));
$civil_status = $resident['civil_status'];
$barangay_name = $resident['barangay_name'];
$municipality_name = $resident['municipality_name'];

// Editable fields defaults
$sn_blg = $_POST['sn_blg'] ?? '';
$lot_area = $_POST['lot_area'] ?? '';
$tree_type = $_POST['tree_type'] ?? '';
$issue_date = $_POST['issue_date'] ?? date('F j, Y');
$punong_barangay = $_POST['punong_barangay'] ?? "Punong Barangay";
$authority_name = $_POST['authority_name'] ?? "Barangay Secretary";
$officer_name = $_POST['officer_name'] ?? "Sangguniang Barangay Member";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_certificate'])) {
    $sn_blg = $_POST['sn_blg'];
    $lot_area = $_POST['lot_area'];
    $tree_type = $_POST['tree_type'];
    $issue_date = $_POST['issue_date'];
    $punong_barangay = $_POST['punong_barangay'];
    $authority_name = $_POST['authority_name'];
    $officer_name = $_POST['officer_name'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Barangay Certification – Land Ownership & Tree Cutting Clearance – <?php echo htmlspecialchars($full_name); ?> - Biliran Provincial Information Management and Reporting System</title>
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
    .certificate-body table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 20px;
        font-size: 16px;
    }
    .certificate-body th, .certificate-body td {
        padding: 8px 12px;
        border: 1px solid #ddd;
        text-align: left;
        vertical-align: middle;
    }
    .editable-input {
        border: 1px solid #ccc;
        border-radius: 4px;
        padding: 6px 8px;
        font-size: 14px;
        width: 100%;
        box-sizing: border-box;
    }
    .issuance-details {
        font-size: 16px;
        margin: 20px 0;
        white-space: pre-line;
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
        .editable-input {
            border: none;
            box-shadow: none;
            background: transparent;
            pointer-events: none;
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
            margin-top: 20px;
            border-top: 1px solid black;
            padding-top: 5px;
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
        <div>Province of Biliran</div>
        <div>Municipality of Naval</div>
        <div>Barangay Calumpang</div>
        <div>-oOo-</div>
        <div style="margin-top: 15px; font-weight: bold;">OFFICE OF THE PUNONG BARANGAY</div>
    </div>
    <div class="certificate-title">
        BARANGAY CERTIFICATION
    </div>
    <div class="certificate-body">
        <p>TO WHOM IT MAY CONCERN:</p>
        <p>THIS IS TO CERTIFY that <?php echo htmlspecialchars($full_name); ?>, of legal age, <?php echo htmlspecialchars($sex); ?>, <?php echo htmlspecialchars($civil_status); ?>, a Filipino citizen, and the lawful owner of a parcel of land with SN Blg: <input type="text" name="sn_blg" value="<?php echo htmlspecialchars($sn_blg); ?>" class="editable-input" form="certForm" /> and Lot Area: <input type="text" name="lot_area" value="<?php echo htmlspecialchars($lot_area); ?>" class="editable-input" form="certForm" />, located in Barangay Calumpang, Naval, Biliran.</p>
        <p>THIS IS TO CERTIFY FURTHER that there are no objections or anticipated issues against the cutting of <input type="text" name="tree_type" value="<?php echo htmlspecialchars($tree_type); ?>" class="editable-input" form="certForm" /> located in Barangay Calumpang, Naval, Biliran.</p>
        <p>THIS CERTIFICATION is issued upon the request of the interested party for whatever legal purpose it may serve best.</p>
    </div>
    <div class="issuance-details">
        ISSUED this <?php echo htmlspecialchars($issue_date); ?> at Barangay <?php echo htmlspecialchars($barangay_name); ?> Hall, <?php echo htmlspecialchars($municipality_name); ?>, Biliran Province.
        <br /><br />
        O.R. # <input type="text" name="or_number" value="" class="editable-input" form="certForm" style="width: auto;" />
        &nbsp;Issued Amount: Php 130.00
        <br />
        DST: Php 30.00
        <br />
        Issued at: Barangay Calumpang
    </div>
    <div class="signatures">
        <div class="signature-block">
            <div>Punong Barangay</div>
            <div>
                <input type="text" name="punong_barangay" value="<?php echo htmlspecialchars($punong_barangay); ?>" class="signature-input" placeholder="Punong Barangay" form="certForm">
            </div>
        </div>
        <div class="signature-block">
            <div>By the Authority of the Punong Barangay</div>
            <div>
                <input type="text" name="authority_name" value="<?php echo htmlspecialchars($authority_name); ?>" class="signature-input" placeholder="Punong Barangay" form="certForm">
            </div>
            <div style="margin-top: 5px;"></div>
        </div>
        <div class="signature-block">
            <div>Sangguniang Barangay Member<br />(Officer of the Day)</div>
            <div>
                <input type="text" name="officer_name" value="<?php echo htmlspecialchars($officer_name); ?>" class="signature-input" placeholder="Sangguniang Barangay Member" form="certForm">
            </div>
        </div>
    </div>
    <form method="post" id="certForm" class="actions no-print" style="justify-content: center; margin-top: 30px;">
        <button class="btn btn-secondary" onclick="window.location.href='resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>';return false;" type="button">Back to Profile</button>
        <button onclick="printCertificate()" class="btn" type="button">Print Certificate</button>
    </form>
</div>
 <script>
function printCertificate() {
    // Prepare data to send
    const data = new FormData();
    data.append('resident_id', <?php echo $resident_id; ?>);
    data.append('certificate_type', 'Barangay Certification (Land Ownership & Tree Cutting Clearance)');
    data.append('barangay', '<?php echo htmlspecialchars($barangay_name); ?>');
    data.append('municipality', '<?php echo htmlspecialchars($municipality_name); ?>');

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
