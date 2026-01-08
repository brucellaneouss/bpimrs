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

// Get current user info
$user_id = $_SESSION['user_id'];

// Get barangay info
$stmt = $conn->prepare("SELECT b.name as barangay_name, m.name as municipality_name FROM barangays b JOIN municipalities m ON b.municipality_id = m.id WHERE b.id = ?");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$location = $stmt->get_result()->fetch_assoc();

// Get resident details if resident_id is provided
$resident = null;
if ($resident_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM residents WHERE id = ? AND barangay_id = ?");
    $stmt->bind_param("ii", $resident_id, $barangay_id);
    $stmt->execute();
    $resident = $stmt->get_result()->fetch_assoc();
}

// Get all residents for dropdown
$stmt = $conn->prepare("SELECT id, CONCAT(lastname, ', ', firstname, ' ', COALESCE(middlename, '')) as full_name FROM residents WHERE barangay_id = ? ORDER BY lastname, firstname");
$stmt->bind_param("i", $barangay_id);
$stmt->execute();
$residents = $stmt->get_result();

// Check if custom_certificates table exists, if not create it
$table_check = $conn->query("SHOW TABLES LIKE 'custom_certificates'");
if ($table_check->num_rows == 0) {
    $create_table = "CREATE TABLE custom_certificates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        resident_id INT,
        certificate_title VARCHAR(255) NOT NULL,
        certificate_content LONGTEXT,
        certificate_type VARCHAR(50) DEFAULT 'Custom',
        purpose_remarks TEXT,
        created_by INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (resident_id) REFERENCES residents(id) ON DELETE SET NULL,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    )";
    $conn->query($create_table);
}

// Handle form submission for saving draft
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_draft'])) {
    $title = $_POST['certificate_title'] ?? 'Untitled Certificate';
    $content = $_POST['certificate_content'] ?? '';
    $type = $_POST['certificate_type'] ?? 'Custom';
    $purpose = $_POST['purpose_remarks'] ?? '';
    $selected_resident_id = $_POST['resident_id'] ?? $resident_id;
    
    $stmt = $conn->prepare("INSERT INTO custom_certificates (resident_id, certificate_title, certificate_content, certificate_type, purpose_remarks, created_by) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssi", $selected_resident_id, $title, $content, $type, $purpose, $user_id);
    
    if ($stmt->execute()) {
        $success_message = "Certificate draft saved successfully!";
    } else {
        $error_message = "Error saving certificate: " . $stmt->error;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Custom Certificate Editor - Biliran Provincial Information Management and Reporting System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" />
    <link rel="stylesheet" href="../css/style.css" />
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet" />
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f5f5;
            color: #333;
        }
        .sidebar {
            width: 250px;
            background: rgba(255, 255, 255, 0.9);
            border-right: 1px solid #ddd;
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            overflow-y: auto;
            z-index: 1000;
        }
        .sidebar .logo {
            padding: 15px 0;
            text-align: center;
            border-bottom: 1px solid #ddd;
        }
        .sidebar .logo img {
            width: 180px;
            height: auto;
        }
        .sidebar nav {
            padding: 20px 0;
        }
        .sidebar nav a {
            display: flex;
            align-items: center;
            padding: 12px 20px;
            color: #555;
            text-decoration: none;
            transition: all 0.2s;
        }
        .sidebar nav a:hover {
            background: rgba(59, 130, 246, 0.1);
            color: #3B82F6;
        }
        .sidebar nav a i {
            margin-right: 12px;
            width: 20px;
        }
        .main-content {
            margin-left: 250px;
            padding: 20px;
            min-height: 100vh;
        }
        .header-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .header-section h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .header-section h1 i {
            color: #3B82F6;
        }
        .metadata-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #555;
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
        }
        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }
        .toolbar {
            background: white;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
        }
        .toolbar-btn {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 8px 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 14px;
            transition: all 0.2s;
        }
        .toolbar-btn:hover {
            background: #e9ecef;
            border-color: #3B82F6;
            color: #3B82F6;
        }
        .toolbar-btn.active {
            background: #3B82F6;
            color: white;
            border-color: #3B82F6;
        }
        .insert-placeholder {
            position: relative;
        }
        .placeholder-dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            background: white;
            border: 1px solid #ddd;
            border-radius: 6px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            min-width: 200px;
            z-index: 1000;
            display: none;
        }
        .placeholder-dropdown.show {
            display: block;
        }
        .placeholder-item {
            padding: 10px 15px;
            cursor: pointer;
            transition: background 0.2s;
        }
        .placeholder-item:hover {
            background: #f8f9fa;
        }
        .editor-container {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        #editor {
            min-height: 800px;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
            line-height: 1.6;
            padding: 40px;
            background: white;
        }
        .ql-container {
            min-height: 700px;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
        }
        .ql-editor {
            min-height: 700px;
            padding: 40px !important;
            background: white;
        }
        .ql-editor.ql-blank::before {
            left: 40px !important;
            color: #999;
            font-style: normal;
        }
        .actions-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        .action-btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 16px;
        }
        .action-btn.save {
            background: #10B981;
            color: white;
        }
        .action-btn.save:hover {
            background: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        .action-btn.preview {
            background: #3B82F6;
            color: white;
        }
        .action-btn.preview:hover {
            background: #2563EB;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }
        .action-btn.pdf {
            background: #EF4444;
            color: white;
        }
        .action-btn.pdf:hover {
            background: #DC2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }
        .action-btn.print {
            background: #6B7280;
            color: white;
        }
        .action-btn.print:hover {
            background: #4B5563;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(107, 114, 128, 0.3);
        }
        .alert {
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-success {
            background: #D1FAE5;
            color: #065F46;
            border: 1px solid #A7F3D0;
        }
        .alert-error {
            background: #FEE2E2;
            color: #991B1B;
            border: 1px solid #FECACA;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        .modal.show {
            display: flex;
        }
        .modal-content {
            background: white;
            border-radius: 10px;
            width: 90%;
            max-width: 800px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #ddd;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-header h2 {
            font-size: 20px;
            color: #333;
        }
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #666;
        }
        .modal-body {
            padding: 20px;
        }
        .preview-content {
            background: white;
            padding: 40px;
            min-height: 800px;
            font-family: 'Times New Roman', serif;
            font-size: 12pt;
            line-height: 1.5;
        }
        .certificate-header {
            text-align: center;
            margin-bottom: 40px;
            border-bottom: 2px solid #333;
            padding-bottom: 20px;
        }
        .certificate-title {
            font-size: 24pt;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .certificate-body {
            margin: 40px 0;
        }
        .certificate-footer {
            margin-top: 60px;
            text-align: right;
        }
        .signature-line {
            border-top: 1px solid #333;
            width: 300px;
            margin: 40px auto 10px;
        }
        @media (max-width: 768px) {
            .sidebar {
                width: 60px;
            }
            .sidebar nav a span {
                display: none;
            }
            .main-content {
                margin-left: 60px;
            }
            .metadata-section {
                grid-template-columns: 1fr;
            }
            .actions-section {
                flex-direction: column;
            }
            .action-btn {
                width: 100%;
                justify-content: center;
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
            <a href="certifications.php?barangay_id=<?php echo $barangay_id; ?>&resident_id=<?php echo $resident_id; ?>">
                <i class="fas fa-file-alt"></i>
                <span>Certifications</span>
            </a>
            <a href="../messages.php">
                <i class="fas fa-envelope"></i>
                <span>Messages</span>
            </a>
        </nav>
    </div>
    <div class="main-content">
        <!-- Success/Error Messages -->
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>
        
        <div class="header-section">
            <h1><i class="fas fa-file-certificate"></i> Custom Certificate Editor</h1>
            
            <form method="POST" id="certificateForm">
                <div class="metadata-section">
                    <div class="form-group">
                        <label for="certificate_title"><i class="fas fa-heading"></i> Certificate Title</label>
                        <input type="text" id="certificate_title" name="certificate_title" 
                               placeholder="Enter certificate title" value="Custom Barangay Certificate" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="certificate_type"><i class="fas fa-tag"></i> Certificate Type</label>
                        <select id="certificate_type" name="certificate_type">
                            <option value="Custom" selected>Custom</option>
                            <option value="Residency">Residency</option>
                            <option value="Indigency">Indigency</option>
                            <option value="Clearance">Clearance</option>
                            <option value="Attestation">Attestation</option>
                            <option value="Ownership">Ownership</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="resident_id"><i class="fas fa-user"></i> Associated Resident</label>
                        <select id="resident_id" name="resident_id" required>
                            <option value="">-- Select Resident --</option>
                            <?php while ($res = $residents->fetch_assoc()): ?>
                                <option value="<?php echo $res['id']; ?>" 
                                    <?php echo ($res['id'] == $resident_id) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($res['full_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-map-marker-alt"></i> Barangay</label>
                        <input type="text" value="<?php echo htmlspecialchars($location['barangay_name'] ?? ''); ?>" readonly>
                    </div>
                    
                    <div class="form-group" style="grid-column: 1 / -1;">
                        <label for="purpose_remarks"><i class="fas fa-sticky-note"></i> Purpose / Remarks</label>
                        <textarea id="purpose_remarks" name="purpose_remarks" 
                                  placeholder="Enter the purpose or remarks for this certificate"></textarea>
                    </div>
                </div>
                
                <!-- Toolbar -->
                <div class="toolbar">
                    <div class="toolbar-btn" onclick="formatText('bold')" title="Bold">
                        <i class="fas fa-bold"></i>
                    </div>
                    <div class="toolbar-btn" onclick="formatText('italic')" title="Italic">
                        <i class="fas fa-italic"></i>
                    </div>
                    <div class="toolbar-btn" onclick="formatText('underline')" title="Underline">
                        <i class="fas fa-underline"></i>
                    </div>
                    <div class="toolbar-btn" onclick="setAlignment('left')" title="Align Left">
                        <i class="fas fa-align-left"></i>
                    </div>
                    <div class="toolbar-btn" onclick="setAlignment('center')" title="Align Center">
                        <i class="fas fa-align-center"></i>
                    </div>
                    <div class="toolbar-btn" onclick="setAlignment('right')" title="Align Right">
                        <i class="fas fa-align-right"></i>
                    </div>
                    <div class="toolbar-btn" onclick="setAlignment('justify')" title="Justify">
                        <i class="fas fa-align-justify"></i>
                    </div>
                    
                    <select class="toolbar-btn" onchange="setFontSize(this.value)" title="Font Size">
                        <option value="">Size</option>
                        <option value="12px">12px</option>
                        <option value="14px" selected>14px</option>
                        <option value="16px">16px</option>
                        <option value="18px">18px</option>
                        <option value="20px">20px</option>
                        <option value="24px">24px</option>
                    </select>
                    
                    <select class="toolbar-btn" onchange="setFontFamily(this.value)" title="Font Family">
                        <option value="">Font</option>
                        <option value="'Times New Roman', serif" selected>Times New Roman</option>
                        <option value="Arial, sans-serif">Arial</option>
                        <option value="'Courier New', monospace">Courier New</option>
                        <option value="Georgia, serif">Georgia</option>
                    </select>
                    
                    <div class="toolbar-btn insert-placeholder" onclick="togglePlaceholderDropdown()">
                        <i class="fas fa-code"></i> Insert Placeholder
                        <div class="placeholder-dropdown" id="placeholderDropdown">
                            <div class="placeholder-item" onclick="insertPlaceholder('{{resident_name}}')">Resident Name</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{resident_full_name}}')">Resident Full Name</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{barangay}}')">Barangay Name</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{municipality}}')">Municipality</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{address}}')">Address</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{date}}')">Current Date</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{age}}')">Age</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{civil_status}}')">Civil Status</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{birthdate}}')">Birth Date</div>
                            <div class="placeholder-item" onclick="insertPlaceholder('{{purpose}}')">Purpose</div>
                        </div>
                    </div>
                    
                    <div class="toolbar-btn" onclick="insertDate()" title="Insert Current Date">
                        <i class="fas fa-calendar-alt"></i> Insert Date
                    </div>
                    
                    <div class="toolbar-btn" onclick="setLineSpacing('1.5')" title="1.5 Line Spacing">
                        <i class="fas fa-text-height"></i> 1.5
                    </div>
                    <div class="toolbar-btn" onclick="setLineSpacing('2')" title="Double Line Spacing">
                        <i class="fas fa-text-height"></i> 2.0
                    </div>
                </div>
                
                <!-- Editor -->
                <div class="editor-container">
                    <div id="editor">
                        <!-- Quill editor will be loaded here -->
                    </div>
                    <textarea id="certificate_content" name="certificate_content" style="display:none;"></textarea>
                </div>
                
                <!-- Action Buttons -->
                <div class="actions-section">
                    <button type="submit" name="save_draft" class="action-btn save">
                        <i class="fas fa-save"></i> Save Draft
                    </button>
                    <button type="button" class="action-btn preview" onclick="previewCertificate()">
                        <i class="fas fa-eye"></i> Preview
                    </button>
                    <button type="button" class="action-btn pdf" onclick="generatePDF()">
                        <i class="fas fa-file-pdf"></i> Generate PDF
                    </button>
                    <button type="button" class="action-btn print" onclick="printCertificate()">
                        <i class="fas fa-print"></i> Print
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Preview Modal -->
    <div class="modal" id="previewModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Certificate Preview</h2>
                <button class="modal-close" onclick="closePreview()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="previewContent" class="preview-content">
                    <!-- Preview will be loaded here -->
                </div>
                <div style="text-align: center; margin-top: 20px;">
                    <button class="action-btn print" onclick="printPreview()">
                        <i class="fas fa-print"></i> Print Preview
                    </button>
                    <button class="action-btn pdf" onclick="generatePDFFromPreview()">
                        <i class="fas fa-file-pdf"></i> Generate PDF
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script>
        // Initialize Quill editor
        var quill = new Quill('#editor', {
            theme: 'snow',
            modules: {
                toolbar: false // We're using our custom toolbar
            },
            placeholder: 'Start typing your certificate content here...'
        });
        
        // Set initial content with template
        quill.setContents([
            { insert: 'REPUBLIC OF THE PHILIPPINES\n', attributes: { bold: true, align: 'center' } },
            { insert: 'PROVINCE OF BILIRAN\n', attributes: { bold: true, align: 'center' } },
            { insert: `MUNICIPALITY OF ${'<?php echo strtoupper($location["municipality_name"] ?? "NAVAL"); ?>'}\n`, attributes: { bold: true, align: 'center' } },
            { insert: `BARANGAY ${'<?php echo strtoupper($location["barangay_name"] ?? ""); ?>'}\n\n`, attributes: { bold: true, align: 'center' } },
            { insert: 'OFFICE OF THE BARANGAY CAPTAIN\n\n', attributes: { bold: true, align: 'center' } },
            { insert: 'CERTIFICATION\n\n', attributes: { bold: true, size: '24px', align: 'center' } },
            { insert: 'TO WHOM IT MAY CONCERN:\n\n', attributes: { bold: true } },
            { insert: '\tThis is to certify that ' },
            { insert: '{{resident_name}}', attributes: { bold: true } },
            { insert: ', of legal age, ' },
            { insert: '{{civil_status}}', attributes: { bold: true } },
            { insert: ', ' },
            { insert: '{{age}}', attributes: { bold: true } },
            { insert: ' years old, Filipino, and a bona fide resident of ' },
            { insert: '{{barangay}}', attributes: { bold: true } },
            { insert: ', ' },
            { insert: '{{municipality}}', attributes: { bold: true } },
            { insert: ', Biliran.\n\n' },
            { insert: '\tThis certification is issued upon the request of the above-named person for ' },
            { insert: '{{purpose}}', attributes: { bold: true } },
            { insert: '.\n\n' },
            { insert: '\tIssued this ' },
            { insert: '{{date}}', attributes: { bold: true } },
            { insert: ' at Barangay ' },
            { insert: '{{barangay}}', attributes: { bold: true } },
            { insert: ', ' },
            { insert: '{{municipality}}', attributes: { bold: true } },
            { insert: ', Biliran.\n\n\n\n\n\n' },
            { insert: '___________________________\n', attributes: { align: 'right' } },
            { insert: 'BARANGAY CAPTAIN\n', attributes: { align: 'right', bold: true } },
            { insert: `Barangay ${'<?php echo $location["barangay_name"] ?? ""; ?>'}\n`, attributes: { align: 'right' } }
        ]);
        
        // Formatting functions
        function formatText(format) {
            quill.format(format, !quill.getFormat()[format]);
            updateToolbarButtons();
        }
        
        function setAlignment(align) {
            quill.format('align', align);
            updateToolbarButtons();
        }
        
        function setFontSize(size) {
            quill.format('size', size);
        }
        
        function setFontFamily(font) {
            quill.format('font', font);
        }
        
        function setLineSpacing(spacing) {
            quill.format('lineHeight', spacing);
        }
        
        function insertDate() {
            var today = new Date();
            var options = { year: 'numeric', month: 'long', day: 'numeric' };
            var dateString = today.toLocaleDateString('en-US', options);
            quill.insertText(quill.getSelection().index, dateString);
        }
        
        function insertPlaceholder(placeholder) {
            quill.insertText(quill.getSelection().index, placeholder, { color: '#3B82F6', bold: true });
            togglePlaceholderDropdown();
        }
        
        function togglePlaceholderDropdown() {
            document.getElementById('placeholderDropdown').classList.toggle('show');
        }
        
        // Close placeholder dropdown when clicking outside
        document.addEventListener('click', function(event) {
            var dropdown = document.getElementById('placeholderDropdown');
            var button = document.querySelector('.insert-placeholder');
            if (!button.contains(event.target) && !dropdown.contains(event.target)) {
                dropdown.classList.remove('show');
            }
        });
        
        // Update toolbar button states
        function updateToolbarButtons() {
            var format = quill.getFormat();
            document.querySelectorAll('.toolbar-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            if (format.bold) {
                document.querySelector('[onclick*="bold"]').classList.add('active');
            }
            if (format.italic) {
                document.querySelector('[onclick*="italic"]').classList.add('active');
            }
            if (format.underline) {
                document.querySelector('[onclick*="underline"]').classList.add('active');
            }
            if (format.align) {
                document.querySelector('[onclick*="' + format.align + '"]').classList.add('active');
            }
        }
        
        // Update hidden textarea with editor content before form submission
        document.getElementById('certificateForm').addEventListener('submit', function() {
            document.getElementById('certificate_content').value = quill.root.innerHTML;
        });
        
        // Preview functions
        function previewCertificate() {
            var title = document.getElementById('certificate_title').value;
            var content = quill.root.innerHTML;
            var residentId = document.getElementById('resident_id').value;
            
            // Fetch resident data for placeholders
            fetch('get_resident_data.php?resident_id=' + residentId)
                .then(response => response.json())
                .then(residentData => {
                    // Replace placeholders with actual data
                    var processedContent = content
                        .replace(/{{resident_name}}/g, residentData.full_name || '__________')
                        .replace(/{{resident_full_name}}/g, residentData.full_name_with_middle || '__________')
                        .replace(/{{barangay}}/g, '<?php echo $location["barangay_name"] ?? ""; ?>')
                        .replace(/{{municipality}}/g, '<?php echo $location["municipality_name"] ?? ""; ?>')
                        .replace(/{{address}}/g, residentData.address || '__________')
                        .replace(/{{date}}/g, new Date().toLocaleDateString('en-US', { 
                            year: 'numeric', 
                            month: 'long', 
                            day: 'numeric' 
                        }))
                        .replace(/{{age}}/g, residentData.age || '__________')
                        .replace(/{{civil_status}}/g, residentData.civil_status || '__________')
                        .replace(/{{birthdate}}/g, residentData.birthdate || '__________')
                        .replace(/{{purpose}}/g, document.getElementById('purpose_remarks').value || '__________');
                    
                    // Create preview HTML
                    var previewHTML = `
                        <div class="certificate-header">
                            <div class="certificate-title">${title}</div>
                        </div>
                        <div class="certificate-body">
                            ${processedContent}
                        </div>
                        <div class="certificate-footer">
                            <div class="signature-line"></div>
                            <div>BARANGAY CAPTAIN</div>
                            <div>Barangay <?php echo $location['barangay_name'] ?? ''; ?></div>
                        </div>
                    `;
                    
                    document.getElementById('previewContent').innerHTML = previewHTML;
                    document.getElementById('previewModal').classList.add('show');
                })
                .catch(error => {
                    console.error('Error fetching resident data:', error);
                    alert('Error loading resident data. Please try again.');
                });
        }
        
        function closePreview() {
            document.getElementById('previewModal').classList.remove('show');
        }
        
        function printPreview() {
            var printContent = document.getElementById('previewContent').innerHTML;
            var printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Certificate Preview</title>
                    <style>
                        body { font-family: 'Times New Roman', serif; margin: 40px; }
                        .certificate-header { text-align: center; margin-bottom: 40px; }
                        .certificate-title { font-size: 24pt; font-weight: bold; margin-bottom: 10px; }
                        .certificate-body { margin: 40px 0; line-height: 1.5; }
                        .certificate-footer { margin-top: 60px; text-align: right; }
                        .signature-line { border-top: 1px solid #333; width: 300px; margin: 40px auto 10px; }
                        @media print {
                            body { margin: 0; padding: 20px; }
                        }
                    </style>
                </head>
                <body>
                    ${printContent}
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }
        
        function generatePDF() {
            previewCertificate();
            setTimeout(() => {
                generatePDFFromPreview();
            }, 500);
        }
        
        function generatePDFFromPreview() {
            var element = document.getElementById('previewContent');
            var title = document.getElementById('certificate_title').value;
            
            var opt = {
                margin:       0.5,
                filename:     title.replace(/\s+/g, '_') + '.pdf',
                image:        { type: 'jpeg', quality: 0.98 },
                html2canvas:  { scale: 2 },
                jsPDF:        { unit: 'in', format: 'letter', orientation: 'portrait' }
            };
            
            html2pdf().set(opt).from(element).save();
        }
        
        function printCertificate() {
            previewCertificate();
            setTimeout(() => {
                printPreview();
            }, 500);
        }
        
        // Initialize toolbar buttons
        updateToolbarButtons();
        
        // Update toolbar on text selection
        quill.on('selection-change', updateToolbarButtons);
        
        // Auto-save functionality (optional)
        var autoSaveInterval;
        function startAutoSave() {
            if (autoSaveInterval) clearInterval(autoSaveInterval);
            autoSaveInterval = setInterval(function() {
                console.log('Auto-saving...');
                // Implement auto-save logic here
            }, 30000); // Auto-save every 30 seconds
        }
        
        function stopAutoSave() {
            if (autoSaveInterval) clearInterval(autoSaveInterval);
        }
        
        // Start auto-save when page loads
        startAutoSave();
    </script>
</body>
</html>