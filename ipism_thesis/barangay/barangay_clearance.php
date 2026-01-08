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

// Fetch resident and household profile details
// Assuming household profile info is in residents table joined with barangays and municipalities
$stmt = $conn->prepare("
    SELECT r.firstname, r.middlename, r.lastname, r.age, r.sex, r.civil_status, r.birthdate,
           b.name AS barangay_name, m.name AS municipality_name
    FROM residents r
    JOIN barangays b ON r.barangay_id = b.id
    JOIN municipalities m ON b.municipality_id = m.id
    WHERE r.id = ? AND r.barangay_id = ?
");
$stmt->bind_param("ii", $resident_id, $barangay_id);
$stmt->execute();
$resident = $stmt->get_result()->fetch_assoc();

if (!$resident) {
    header('Location: residents.php?barangay_id=' . $barangay_id);
    exit;
}

// Create location array for JavaScript compatibility
$location = [
    'barangay_name' => $resident['barangay_name'],
    'municipality_name' => $resident['municipality_name']
];

$prepared_by = $_POST['prepared_by'] ?? "Barangay Secretary";
$approved_by = $_POST['approved_by'] ?? "Punong Barangay";
$or_number = $_POST['or_number'] ?? "";
$issue_date = $_POST['issue_date'] ?? date('F j, Y');
$amount_paid = $_POST['amount'] ?? "";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_certificate'])) {
    $prepared_by = $_POST['prepared_by'];
    $approved_by = $_POST['approved_by'];
    $or_number = $_POST['or_number'];
    $issue_date = $_POST['issue_date'];
    $amount_paid = $_POST['amount'];
}


// Format resident full name and birthdate
$full_name = trim($resident['firstname'] . ' ' . $resident['middlename'] . ' ' . $resident['lastname']);
$birthdate_formatted = date('F j, Y', strtotime($resident['birthdate']));
$validity_period = "3 months";
$place_issued = $resident['barangay_name'] . ', ' . $resident['municipality_name'] . ', Biliran';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Barangay Clearance - <?php echo htmlspecialchars($full_name); ?> - Biliran Provincial Information Management and Reporting System</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
<link rel="stylesheet" href="../css/style.css" />
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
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
        background: rgba(255, 255, 255, 0.8);
        backdrop-filter: blur(10px);
        border-radius: 20px;
        padding: 25px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.2);
        margin-bottom: 30px;
        flex: 1;
        overflow-y: auto;
    }
    .certificate-header {
        text-align: center;
        margin-bottom: 30px;
        font-weight: 600;
        font-size: 18px;
        color: #333;
    }
    .certificate-title {
        text-align: center;
        font-weight: 700;
        font-size: 24px;
        margin-bottom: 30px;
        text-decoration: underline;
        color: #333;
    }
    .certificate-body {
        font-size: 16px;
        line-height: 1.7;
        margin-bottom: 40px;
        color: #333;
        text-align: justify;
        text-indent: 40px;
    }
    .certificate-signatures {
        display: flex;
        justify-content: space-between;
        font-size: 16px;
        color: #333;
    }
    .signature-block {
        text-align: center;
        width: 45%;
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
    .actions {
        display: flex;
        gap: 15px;
        justify-content: center;
        margin-top: 20px;
    }
    .btn, .btn-secondary {
        padding: 12px 24px;
        font-size: 14px;
        font-weight: 600;
        border-radius: 12px;
        cursor: pointer;
        transition: all 0.3s ease;
        text-decoration: none;
        display: inline-block;
        text-align: center;
        border: none;
    }
    .btn {
        background: #3B82F6;
        color: white;
    }
    .btn:hover {
        background: #2563EB;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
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
            font-family: 'Poppins', sans-serif;
            background-color: white !important;
            height: auto !important;
            overflow: visible !important;
            padding: 0 !important;
        }
        .sidebar, .top-bar, .form, .actions, .content.no-print {
            display: none !important;
        }
        .main-content {
            padding: 0 !important;
            height: auto !important;
            overflow: visible !important;
            background: white !important;
        }
        .certificate {
            box-shadow: none !important;
            border: none !important;
            backdrop-filter: none !important;
            background: white !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: visible !important;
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
        .inline-input {
            display: none !important;
        }
        .inline-input::after {
            content: attr(value);
            display: inline;
            font-family: 'Poppins', sans-serif;
            font-size: 16px;
            color: #333;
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
    <div class="main-content">
        <div class="top-bar">
            <div class="title">
                <h1>Barangay Clearance</h1>
                <p><?php echo $full_name; ?></p>
            </div>
            <div class="indicators">
                <i class="fas fa-user" onclick="window.location.href='../profile.php'"></i>
            </div>
        </div>

        <div class="content">
            <div class="card certificate">
                <div class="certificate-header">
                    <div>Republic of the Philippines</div>
                    <div>Province of Biliran</div>
                    <div>Municipality of <?php echo htmlspecialchars($resident['municipality_name']); ?></div>
                    <div>Barangay <?php echo htmlspecialchars($resident['barangay_name']); ?></div>
                    <div style="margin-top: 20px; font-weight: bold;">OFFICE OF THE PUNONG BARANGAY</div>
                </div>
                <div class="certificate-title">
                    BARANGAY CLEARANCE
                </div>
                <div class="certificate-body">
                    <p>This is to certify that <strong><?php echo htmlspecialchars($full_name); ?></strong>, <strong><?php echo intval($resident['age']); ?></strong> years old, a Filipino citizen, <strong><?php echo htmlspecialchars($resident['sex']); ?></strong>, <strong><?php echo htmlspecialchars($resident['civil_status']); ?></strong>, was born on <strong><?php echo htmlspecialchars($birthdate_formatted); ?></strong>, and is a resident of Barangay <strong><?php echo htmlspecialchars($resident['barangay_name']); ?></strong>, Municipality of <strong><?php echo htmlspecialchars($resident['municipality_name']); ?></strong>, Biliran.</p>
                    <p>He/She is of good moral character and has no criminal or derogatory record in the Katarungang Pambarangay.</p>
                </div>
                <div class="checkboxes certificate-body">
                    <label><input type="checkbox"> Employment</label>
                    <label><input type="checkbox"> Scholarship</label>
                    <label><input type="checkbox"> NBI Clearance</label>
                    <label><input type="checkbox"> Police Clearance</label>
                    <label><input type="checkbox"> Travel Abroad</label>
                    <label><input type="checkbox"> Other (please specify): <input type="text" class="inline-input" placeholder="Specify here"></label>
                    <label><input type="checkbox"> Related Certifications: <input type="text" class="inline-input" placeholder="List certifications"></label>
                </div>
                <div class="certificate-body legal-reference">
                    Sec. 152, Par (c) of RA 7160 and Barangay Tax Ordinance No. 2017-01
                </div>
                <div class="certificate-body issuance">
                    <div><strong>Validity Period:</strong> 3 months</div>
                    <div><strong>Issuance Date:</strong> <?php echo htmlspecialchars($issue_date); ?></div>
                    <div><strong>OR Number:</strong> <input type="text" class="inline-input" value="<?php echo htmlspecialchars($or_number); ?>" placeholder="Enter OR Number"></div>
                    <div><strong>Amount Paid:</strong> <input type="text" class="inline-input" value="<?php echo htmlspecialchars($amount_paid); ?>" placeholder="Enter amount"></div>
                    <div><strong>Place Issued:</strong> <?php echo htmlspecialchars($place_issued); ?></div>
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
                            <input type="text" name="approved_by" value="<?php echo htmlspecialchars($approved_by); ?>" class="signature-input" placeholder="SB Member">
                        </div>
                        <div style="margin-top: 5px;">                 Sangguniang Barangay Member
		                            						               (Officer of the Day)  
</div>
                    </div>
                </div>
            </div>
            <div class="actions no-print">
                <a href="resident_profile.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>" class="btn btn-secondary">Back to Profile</a>
                <button onclick="printCertificate()" class="btn">Print Certificate</button>
            </div>
        </div>
    </div>

   <script>
function printCertificate() {
    // Prepare data to send
    const data = new FormData();
    data.append('resident_id', <?php echo $resident_id; ?>);
    data.append('certificate_type', 'Barangay Clearance');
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
