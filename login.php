<?php
require_once 'config.php';
require_once 'utility_functions.php';

$flash = consume_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Event Ticketing System</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }
        
        .login-container {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 420px;
        }
        
        .logo {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .logo h1 {
            color: #667eea;
            font-size: 28px;
            margin-bottom: 5px;
        }
        
        .logo p {
            color: #666;
            font-size: 14px;
        }
        
        h2 {
            margin-bottom: 30px;
            color: #333;
            text-align: center;
            font-size: 24px;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 600;
            font-size: 14px;
        }
        
        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 15px;
            transition: border-color 0.3s;
        }
        
        input[type="text"]:focus,
        input[type="password"]:focus {
            outline: none;
            border-color: #667eea;
        }
        
        button {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }
        
        button:active {
            transform: translateY(0);
        }
        
        .error {
            background: #fee;
            color: #c33;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
            font-size: 14px;
            border: 1px solid #fcc;
        }
        
        .demo-info {
            margin-top: 25px;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #667eea;
        }
        
        .demo-info h4 {
            margin-bottom: 12px;
            color: #667eea;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .demo-info p {
            margin-bottom: 8px;
            font-size: 13px;
            color: #555;
        }
        
        .demo-info strong {
            color: #333;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <h1>🎫 TicketMaster</h1>
            <p>Event Ticketing System</p>
        </div>
        
        <h2>Login to Continue</h2>
        
        <?php
        if ($flash && isset($flash['message'])) {
            $type = isset($flash['type']) ? (string)$flash['type'] : 'info';
            $style = '';
            if ($type === 'success') {
                $style = 'background: #efe; color: #3c3; border-color: #cfc;';
            }
            if ($type === 'error') {
                $style = 'background: #fee; color: #c33; border-color: #fcc;';
            }
            echo '<div id="flash-message" class="error" style="' . h($style) . '">' . h($flash['message']) . '</div>';
        }
        if (isset($_GET['error']) && $_GET['error'] === 'invalid') {
            echo '<div class="error">Invalid username or password. Please try again.</div>';
        }
        ?>
        
        <form action="login_action.php" method="POST">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autofocus>
            </div>
            
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            
            <button type="submit">Login</button>
        </form>
        
        <!-- Demo account info removed on request -->
    </div>
<script>
// Hide the one-time flash message after 2 seconds.
(function () {
    const el = document.getElementById('flash-message');
    if (!el) return;
    window.setTimeout(() => {
        el.style.display = 'none';
    }, 2000);
})();
</script>
</body>
</html>

