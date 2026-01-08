<?php
session_start();
require_once 'includes/config.php';

if (isset($_SESSION['user_id'])) {
    // Check for barangay_id if role is barangay
    if ($_SESSION['role'] == 'barangay' && !$_SESSION['barangay_id']) {
        header('Location: logout.php');
        exit;
    }
    // Redirect based on role
    switch ($_SESSION['role']) {
        case 'admin':
            header('Location: admin/dashboard.php');
            break;
        case 'municipal':
            header('Location: municipal/dashboard.php');
            break;
        case 'barangay':
            header('Location: barangay/dashboard.php');
            break;
    }
    exit;
}

// Pre-fill fields from cookies if they exist
$prefill_username = '';
$prefill_password = '';
if (isset($_COOKIE['username']) && isset($_COOKIE['password'])) {
    $prefill_username = base64_decode($_COOKIE['username']);
    $prefill_password = base64_decode($_COOKIE['password']);
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $password = $_POST['password'];

    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT id, password, role, municipality_id, barangay_id FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['municipality_id'] = $user['municipality_id'];
            $_SESSION['barangay_id'] = $user['barangay_id'];

            // Handle Remember Me
            if (isset($_POST['remember'])) {
                // Set cookies for 30 days
                setcookie('username', base64_encode($username), time() + (30 * 24 * 60 * 60), '/');
                setcookie('password', base64_encode($password), time() + (30 * 24 * 60 * 60), '/');
            } else {
                // Delete cookies
                setcookie('username', '', time() - 3600, '/');
                setcookie('password', '', time() - 3600, '/');
            }

            // Redirect based on role
            switch ($user['role']) {
                case 'admin':
                    header('Location: admin/dashboard.php');
                    break;
                case 'municipal':
                    header('Location: municipal/dashboard.php');
                    break;
                case 'barangay':
                    header('Location: barangay/dashboard.php');
                    break;
                case 'household_encoder':
                    header('Location: household_encoder/dashboard.php');
                    break;
            }
            exit;
        } else {
            $error = 'Invalid password';
        }
    } else {
        $error = 'User not found';
    }
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Biliran Provincial Information Management and Reporting System - Login</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Poppins', sans-serif;
            background: url('images/Biliran-logo.jpg');
            background-attachment: fixed;
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            position: relative;
        }
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.05);
            filter: blur(5px);
            z-index: -1;
        }
        .login-container {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
            padding: 40px;
            width: 100%;
            max-width: 400px;
            text-align: center;
            position: relative;
        }
        .login-container h1 {
            font-size: 24px;
            color: #FFFFFF;
            margin-bottom: 30px;
            font-weight: 700;
            line-height: 1.2;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.5);
        }
        .form-group {
            margin-bottom: 20px;
            position: relative;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #FFFFFF;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .form-group label .fa {
            color: rgba(255, 255, 255, 0.7);
            font-size: 16px;
        }
        .form-group input {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.1);
            color: #FFFFFF;
            font-size: 16px;
            box-sizing: border-box;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-group input::placeholder {
            color: rgba(255, 255, 255, 0.7);
        }
        .form-group input:focus {
            outline: none;
            border-color: #FFFFFF;
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.3);
        }
        .remember-forgot {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 20px;
            font-size: 14px;
        }
        .remember-forgot label {
            color: #FFFFFF;
            display: flex;
            align-items: center;
        }
        .remember-forgot input[type="checkbox"] {
            margin-right: 8px;
            accent-color: #FFFFFF;
        }
        .remember-forgot a {
            color: #FFFFFF;
            text-decoration: none;
            margin-left: 15px;
        }
        .remember-forgot a:hover {
            text-decoration: underline;
        }
        button {
            width: 100%;
            padding: 14px;
            background: #2E3B28;
            color: #FFFFFF;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease;
        }
        button:hover {
            background: #1F2A1C;
            transform: translateY(-2px);
        }
        .error {
            color: #EF4444;
            font-size: 14px;
            margin-bottom: 15px;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.5);
        }
        @media (max-width: 480px) {
            .login-container {
                padding: 30px 20px;
                margin: 20px;
            }
            .login-container h1 {
                font-size: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h1>BPIMRS</h1>
        <form method="POST" action="">
            <div class="form-group">
                <label for="username"><i class="fas fa-user"></i> Username</label>
                <input type="text" id="username" name="username" placeholder="Enter your username" value="<?php echo htmlspecialchars($prefill_username); ?>" required>
            </div>
            <div class="form-group">
                <label for="password"><i class="fas fa-lock"></i> Password</label>
                <input type="password" id="password" name="password" placeholder="Enter your password" value="<?php echo htmlspecialchars($prefill_password); ?>" required>
            </div>
            <div class="remember-forgot">
                <label>
                    <input type="checkbox" name="remember"> Remember Me
                </label>
                <a href="forgot_password.php">Forgot Password?</a>
            </div>
            <?php if ($error): ?>
                <p class="error"><?php echo htmlspecialchars($error); ?></p>
            <?php endif; ?>
            <button type="submit">LOGIN</button>
        </form>
    </div>
</body>
</html>
