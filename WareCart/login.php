
<?php
session_start();
require_once 'config/database.php';

$error = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($identity === '' || $password === '') {
        $error = "Please enter your username and password.";
    } else {

        $sql = "SELECT * FROM app_users
                WHERE username = ? OR email = ?
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $identity, $identity);
        $stmt->execute();

        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if ($user && $user['status'] === 'active'
            && password_verify($password, $user['password_hash'])) {

            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];

            header("Location: dashboard.php");
            exit;

        } else {
            $error = "Invalid username or password.";
        }

        $stmt->close();
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WareCart | Warehouse Portal</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: "Segoe UI", Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            background:
                linear-gradient(rgba(28, 38, 100, 0.25),
                                rgba(42, 30, 100, 0.35)),
                url("warehouse-bg.png") center center / cover no-repeat fixed;
        }

        .login-card {
            width: 100%;
            max-width: 420px;
            padding: 38px 35px;
            background: rgba(255, 255, 255, 0.86);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.8);
            border-radius: 24px;
            box-shadow: 0 20px 55px rgba(26, 35, 100, 0.25);
            animation: fadeIn 0.8s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(25px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .logo {
            width: 65px;
            height: 65px;
            margin: 0 auto 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 18px;
            color: white;
            font-size: 32px;
            background: linear-gradient(135deg, #168cff, #8246e8);
        }

        h1 {
            text-align: center;
            color: #202b68;
            font-size: 29px;
            margin-bottom: 7px;
        }

        .subtitle {
            text-align: center;
            color: #777b9a;
            font-size: 14px;
            margin-bottom: 30px;
        }

        .form-group {
            margin-bottom: 19px;
        }

        label {
            display: block;
            color: #30365f;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .input-box {
            position: relative;
        }

        input[type="text"],
        input[type="password"],
        input[type="email"] {
            width: 100%;
            padding: 14px 15px;
            border: 1px solid #d9dcf0;
            border-radius: 12px;
            outline: none;
            background: rgba(255, 255, 255, 0.9);
            color: #292d55;
            font-size: 15px;
            transition: 0.3s;
        }

        input:focus {
            border-color: #6875ed;
            box-shadow: 0 0 0 3px rgba(104, 117, 237, 0.13);
        }

        .password-input {
            padding-right: 48px !important;
        }

        .toggle-password {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: none;
            color: #60658b;
            cursor: pointer;
            font-size: 19px;
        }

        .options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin: 5px 0 25px;
            font-size: 13px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 7px;
            color: #44496d;
        }

        .remember input {
            accent-color: #6655e8;
            width: 15px;
            height: 15px;
        }

        a {
            color: #6550d9;
            text-decoration: none;
            font-weight: 600;
        }

        a:hover {
            text-decoration: underline;
        }

        .login-btn {
            width: 100%;
            padding: 15px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(110deg, #168cff, #8143e9);
            color: white;
            font-size: 17px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 8px 18px rgba(91, 78, 220, 0.25);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .login-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 24px rgba(91, 78, 220, 0.35);
        }

        .login-btn:active {
            transform: scale(0.98);
        }

        .error {
            display: none;
            color: #d12f55;
            background: #fff0f3;
            padding: 10px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 15px;
        }

        .footer {
            text-align: center;
            margin-top: 23px;
            color: #777b9a;
            font-size: 12px;
        }

        @media (max-width: 480px) {
            body {
                padding: 15px;
                background-attachment: scroll;
            }

            .login-card {
                padding: 30px 22px;
                border-radius: 20px;
            }

            h1 {
                font-size: 25px;
            }

            .options {
                font-size: 12px;
            }
        }
    </style>
</head>

<body>

    <main class="login-card">

        <div class="logo" aria-hidden="true">🛒</div>

        <h1>Warehouse Portal</h1>
        <p class="subtitle">Your Smart Retail Management System</p>

        <form id="loginForm" action="login.php" method="POST" novalidate>

            <div class="error" id="errorMessage" role="alert">
    <?php echo htmlspecialchars($error); ?>
</div>

            <div class="form-group">
                <label for="identity">Email / Username</label>
                <input
                    type="text"
                    id="identity"
                    name="identity"
                    placeholder="Enter your email or username"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>

                <div class="input-box">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="password-input"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        id="togglePassword"
                        aria-label="Show password"
                    >👁</button>
                </div>
            </div>

            <div class="options">
                <label class="remember">
                    <input type="checkbox" id="remember">
                    Remember me
                </label>

                <a href="#" id="forgotPassword">Forgot password?</a>
            </div>

            <button type="submit" class="login-btn">
                Login →
            </button>

        </form>

        <p class="footer">
            © 2026 WareCart | All Rights Reserved
        </p>

    </main>

    <script>
        const loginForm = document.getElementById("loginForm");
        const identity = document.getElementById("identity");
        const password = document.getElementById("password");
        const errorMessage = document.getElementById("errorMessage");
        const togglePassword = document.getElementById("togglePassword");

        // Show or hide password
        togglePassword.addEventListener("click", function () {
            const isHidden = password.type === "password";

            password.type = isHidden ? "text" : "password";
            togglePassword.textContent = isHidden ? "🙈" : "👁";
            togglePassword.setAttribute(
                "aria-label",
                isHidden ? "Hide password" : "Show password"
            );
        });

        // Display validation messages
        function showError(message) {
            errorMessage.textContent = message;
            errorMessage.style.display = "block";
        }

        // Basic form validation
        
           
loginForm.addEventListener("submit", function (event) {

    errorMessage.style.display = "none";

    const username = identity.value.trim();
    const userPassword = password.value;

    if (username === "") {
        event.preventDefault();
        showError("Please enter your email or username.");
        identity.focus();
        return;
    }

    if (userPassword.trim() === "") {
        event.preventDefault();
        showError("Please enter your password.");
        password.focus();
        return;
    }

    if (userPassword.length < 8) {
        event.preventDefault();
        showError("Password must be at least 8 characters.");
        password.focus();
        return;
    }

    // Valid input: allow form submission to PHP
});
            
            

        
    </script>

</body>
</html>
