<?php
// Add this at the very top of register.php
require_once 'config.php';

// Generate CSRF token
$csrf_token = Security::generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account - EarnCrypto</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #6c63ff;
            --primary-glow: rgba(108, 99, 255, 0.4);
            --secondary: #4a44d6;
            --accent: #ff6b9d;
            --accent-glow: rgba(255, 107, 157, 0.4);
            --success: #00d4aa;
            --warning: #ffb74d;
            --danger: #ff6b6b;
            --dark: #1a1a2e;
            --darker: #0f0f1a;
            --light: #f8f9ff;
            --card-bg: rgba(255, 255, 255, 0.08);
            --card-border: rgba(255, 255, 255, 0.12);
            --gradient-primary: linear-gradient(135deg, #6c63ff 0%, #4a44d6 50%, #ff6b9d 100%);
            --gradient-secondary: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --gradient-accent: linear-gradient(135deg, #ff6b9d 0%, #ffa36c 100%);
            --gradient-dark: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
            --shadow-glow: 0 8px 32px rgba(108, 99, 255, 0.2);
            --shadow-card: 0 4px 20px rgba(0, 0, 0, 0.15);
            --border-radius: 20px;
            --border-radius-sm: 12px;
            --border-radius-lg: 28px;
            --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--gradient-dark);
            color: var(--light);
            line-height: 1.6;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Mobile App Container */
        .app-container {
            max-width: 428px;
            margin: 0 auto;
            min-height: 100vh;
            background: var(--gradient-dark);
            position: relative;
            overflow: hidden;
        }

        .app-container::before {
            content: '';
            position: fixed;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, var(--primary-glow) 0%, transparent 70%);
            opacity: 0.1;
            animation: float 20s infinite linear;
            pointer-events: none;
        }

        @keyframes float {
            0% { transform: translate(0, 0) rotate(0deg); }
            100% { transform: translate(-50%, -50%) rotate(360deg); }
        }

        /* Header */
        .app-header {
            background: rgba(26, 26, 46, 0.8);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--card-border);
            padding: 20px;
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .header-content {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.4rem;
            font-weight: 800;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .logo-icon {
            width: 40px;
            height: 40px;
            background: var(--gradient-primary);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            font-weight: 700;
            color: white;
            box-shadow: var(--shadow-glow);
        }

        /* Main Content */
        .main-content {
            padding: 30px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: calc(100vh - 80px);
        }

        .auth-card {
            background: var(--card-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 32px 24px;
            width: 100%;
            max-width: 380px;
            box-shadow: var(--shadow-glow);
            transition: var(--transition);
        }

        .auth-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 40px var(--primary-glow);
        }

        .auth-header {
            text-align: center;
            margin-bottom: 32px;
        }

        .auth-title {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 8px;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .auth-subtitle {
            font-size: 1rem;
            color: rgba(255, 255, 255, 0.7);
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--light);
            font-size: 0.95rem;
        }

        .form-control {
            width: 100%;
            padding: 16px 20px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius-sm);
            font-size: 1rem;
            color: var(--light);
            transition: var(--transition);
            font-family: 'Inter', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-glow);
            background: rgba(255, 255, 255, 0.08);
        }

        .form-control::placeholder {
            color: rgba(255, 255, 255, 0.4);
        }

        .form-hint {
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.6);
            margin-top: 6px;
            display: block;
        }

        .form-hint.success {
            color: var(--success);
        }

        .form-hint.error {
            color: var(--danger);
        }

        /* Button Styles */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 18px 24px;
            background: var(--gradient-primary);
            color: white;
            border: none;
            border-radius: var(--border-radius-lg);
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 20px var(--primary-glow);
            width: 100%;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: var(--transition);
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn:active {
            transform: scale(0.98);
        }

        .btn-glow {
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { box-shadow: 0 4px 20px var(--primary-glow); }
            50% { box-shadow: 0 4px 30px var(--primary-glow), 0 0 40px var(--primary-glow); }
        }

        /* Auth Footer */
        .auth-footer {
            text-align: center;
            margin-top: 24px;
            padding-top: 24px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .auth-footer-text {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.95rem;
        }

        .auth-link {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
        }

        .auth-link:hover {
            color: var(--accent);
        }

        /* Referral Section */
        .referral-section {
            background: rgba(108, 99, 255, 0.1);
            border: 1px solid rgba(108, 99, 255, 0.3);
            border-radius: var(--border-radius-sm);
            padding: 16px;
            margin-bottom: 20px;
        }

        .referral-label {
            font-size: 0.9rem;
            color: var(--primary);
            font-weight: 600;
            margin-bottom: 8px;
            display: block;
        }

        .referral-hint {
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.6);
        }

        /* Password Strength */
        .password-strength {
            margin-top: 8px;
        }

        .strength-bar {
            height: 4px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 2px;
            overflow: hidden;
            margin-bottom: 4px;
        }

        .strength-fill {
            height: 100%;
            width: 0%;
            border-radius: 2px;
            transition: all 0.3s ease;
        }

        .strength-weak { background: var(--danger); width: 33%; }
        .strength-medium { background: var(--warning); width: 66%; }
        .strength-strong { background: var(--success); width: 100%; }

        .strength-text {
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.6);
        }

        /* Notification System */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            left: 20px;
            z-index: 2000;
            background: var(--card-bg);
            backdrop-filter: blur(20px);
            border: 1px solid var(--card-border);
            border-radius: var(--border-radius);
            padding: 16px;
            box-shadow: var(--shadow-glow);
            animation: slideInRight 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .notification.success {
            border-left: 4px solid var(--success);
        }

        .notification.error {
            border-left: 4px solid var(--danger);
        }

        .notification.info {
            border-left: 4px solid var(--primary);
        }

        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .notification-close {
            background: none;
            border: none;
            color: var(--light);
            font-size: 1.2rem;
            cursor: pointer;
            margin-left: auto;
            opacity: 0.7;
            transition: var(--transition);
            padding: 0;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .notification-close:hover {
            opacity: 1;
        }

        /* Loading Spinner */
        .loader-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 15, 26, 0.9);
            backdrop-filter: blur(10px);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            z-index: 3000;
        }

        .loader-spinner {
            width: 60px;
            height: 60px;
            border: 3px solid rgba(255, 255, 255, 0.1);
            border-top: 3px solid var(--primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-bottom: 16px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Password Toggle */
        .password-input-container {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: rgba(255, 255, 255, 0.6);
            cursor: pointer;
            padding: 8px;
            transition: var(--transition);
        }

        .password-toggle:hover {
            color: var(--primary);
        }

        /* Terms Checkbox */
        .terms-group {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 24px;
        }

        .terms-checkbox {
            margin-top: 4px;
            accent-color: var(--primary);
        }

        .terms-label {
            font-size: 0.9rem;
            color: rgba(255, 255, 255, 0.8);
            line-height: 1.4;
        }

        .terms-link {
            color: var(--primary);
            text-decoration: none;
        }

        .terms-link:hover {
            color: var(--accent);
        }

        /* Responsive Design */
        @media (max-width: 428px) {
            .app-container {
                border-radius: 0;
            }
            
            .main-content {
                padding: 20px;
            }
            
            .auth-card {
                padding: 24px 20px;
            }
            
            .auth-title {
                font-size: 1.8rem;
            }
        }

        /* Scrollbar Styling */
        ::-webkit-scrollbar {
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--primary);
            border-radius: 10px;
        }

        /* Selection Color */
        ::selection {
            background: var(--primary-glow);
            color: white;
        }

        /* Ripple Effect */
        @keyframes ripple {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }
    </style>
</head>
<body>
    <div class="app-container">
        <!-- App Header -->
        <header class="app-header">
            <div class="header-content">
                <div class="logo">
                    <div class="logo-icon">₿</div>
                    <span>EarnCrypto</span>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="main-content">
            <div class="auth-card">
                <div class="auth-header">
                    <h1 class="auth-title">Join EarnCrypto</h1>
                    <p class="auth-subtitle">Create your account and start earning</p>
                </div>

                <form id="registerForm">
                     <!-- ADD THE CSRF TOKEN HERE - RIGHT AFTER OPENING FORM TAG -->
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="action" value="register">
                        
                                        
                    <div class="form-group">
                        <label class="form-label">Full Name</label>
                        <input type="text" class="form-control" name="name" placeholder="Enter your full name" required>
                        <span class="form-hint">Your real name as it appears on official documents</span>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" class="form-control" name="email" placeholder="Enter your email" required>
                       <span class="form-hint">We'll use this for your account login</span>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Password</label>
                        <div class="password-input-container">
                            <input type="password" class="form-control" name="password" placeholder="Create a strong password" required id="passwordInput">
                            <button type="button" class="password-toggle" id="passwordToggle">👁️</button>
                        </div>
                        <div class="password-strength">
                            <div class="strength-bar">
                                <div class="strength-fill" id="strengthFill"></div>
                            </div>
                            <div class="strength-text" id="strengthText">Password strength</div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Confirm Password</label>
                        <div class="password-input-container">
                            <input type="password" class="form-control" name="confirm_password" placeholder="Confirm your password" required id="confirmPasswordInput">
                            <button type="button" class="password-toggle" id="confirmPasswordToggle">👁️</button>
                        </div>
                        <span class="form-hint" id="passwordMatchHint"></span>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Solana Wallet Address</label>
                        <input type="text" class="form-control" name="wallet_address" placeholder="Enter your Solana wallet address" required>
                        <span class="form-hint">This is where we'll send your earnings</span>
                    </div>
                    
                    <div class="referral-section">
                        <label class="referral-label">Referral Code (Optional)</label>
                        <input type="text" class="form-control" name="ref_code" placeholder="Enter referral code if you have one">
                        <span class="referral-hint">Get bonus earnings when you use a referral code</span>
                    </div>

                    <div class="terms-group">
                        <input type="checkbox" class="terms-checkbox" id="termsCheckbox" required>
                        <label for="termsCheckbox" class="terms-label">
                            I agree to the <a href="#" class="terms-link">Terms of Service</a> and <a href="#" class="terms-link">Privacy Policy</a>. I understand that I need to verify my email before I can start earning.
                        </label>
                    </div>
                    
                    <button type="submit" class="btn" id="registerBtn">
                        <span>🚀 Create Account</span>
                    </button>
                </form>

                <div class="auth-footer">
                    <p class="auth-footer-text">
                        Already have an account? 
                        <a href="login.php" class="auth-link">Sign in</a>
                    </p>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Password toggle functionality
        const passwordToggle = document.getElementById('passwordToggle');
        const passwordInput = document.getElementById('passwordInput');
        const confirmPasswordToggle = document.getElementById('confirmPasswordToggle');
        const confirmPasswordInput = document.getElementById('confirmPasswordInput');
        
        passwordToggle.addEventListener('click', function() {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            passwordToggle.textContent = type === 'password' ? '👁️' : '🔒';
        });

        confirmPasswordToggle.addEventListener('click', function() {
            const type = confirmPasswordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            confirmPasswordInput.setAttribute('type', type);
            confirmPasswordToggle.textContent = type === 'password' ? '👁️' : '🔒';
        });

        // Password strength checker
        passwordInput.addEventListener('input', function() {
            checkPasswordStrength(this.value);
            checkPasswordMatch();
        });

        confirmPasswordInput.addEventListener('input', checkPasswordMatch);

        function checkPasswordStrength(password) {
            const strengthFill = document.getElementById('strengthFill');
            const strengthText = document.getElementById('strengthText');
            
            let strength = 0;

            // Check password length
            if (password.length >= 8) strength += 1;
            
            // Check for mixed case
            if (password.match(/([a-z].*[A-Z])|([A-Z].*[a-z])/)) strength += 1;
            
            // Check for numbers
            if (password.match(/([0-9])/)) strength += 1;
            
            // Check for special characters
            if (password.match(/([!,%,&,@,#,$,^,*,?,_,~])/)) strength += 1;

            // Update UI
            switch(strength) {
                case 0:
                    strengthFill.className = 'strength-fill';
                    strengthText.textContent = 'Enter a password';
                    strengthText.style.color = 'rgba(255,255,255,0.6)';
                    break;
                case 1:
                    strengthFill.className = 'strength-fill strength-weak';
                    strengthText.textContent = 'Weak password';
                    strengthText.style.color = 'var(--danger)';
                    break;
                case 2:
                    strengthFill.className = 'strength-fill strength-medium';
                    strengthText.textContent = 'Medium password';
                    strengthText.style.color = 'var(--warning)';
                    break;
                case 3:
                case 4:
                    strengthFill.className = 'strength-fill strength-strong';
                    strengthText.textContent = 'Strong password';
                    strengthText.style.color = 'var(--success)';
                    break;
            }
        }

        function checkPasswordMatch() {
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            const hint = document.getElementById('passwordMatchHint');
            
            if (confirmPassword === '') {
                hint.textContent = '';
                hint.className = 'form-hint';
                return;
            }
            
            if (password === confirmPassword) {
                hint.textContent = '✓ Passwords match';
                hint.className = 'form-hint success';
            } else {
                hint.textContent = '✗ Passwords do not match';
                hint.className = 'form-hint error';
            }
        }

        // Form submission with better error handling
document.getElementById('registerForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    console.log('Form submitted - starting validation');
    
    const registerBtn = document.getElementById('registerBtn');
    const originalText = registerBtn.innerHTML;
    
    // Validate passwords match
    const password = passwordInput.value;
    const confirmPassword = confirmPasswordInput.value;
    
    if (password !== confirmPassword) {
        console.log('Password mismatch error');
        showNotification('❌ Passwords do not match. Please check and try again.', 'error');
        return;
    }
    
    // Validate password strength
    if (password.length < 8) {
        console.log('Password too short error');
        showNotification('❌ Password must be at least 8 characters long.', 'error');
        return;
    }

    // Validate terms checkbox
    if (!document.getElementById('termsCheckbox').checked) {
        console.log('Terms not accepted error');
        showNotification('❌ Please agree to the Terms of Service and Privacy Policy.', 'error');
        return;
    }

    // Show loading state
    registerBtn.innerHTML = '<div class="loader-spinner" style="width: 20px; height: 20px; border-width: 2px;"></div> Processing...';
    registerBtn.disabled = true;
    
    const formData = new FormData(this);
    
    // Log form data for debugging
    console.log('Form data:', {
        name: formData.get('name'),
        email: formData.get('email'),
        wallet_address: formData.get('wallet_address'),
        action: formData.get('action'),
        csrf_token: formData.get('csrf_token')
    });
    
    console.log('Sending registration request to auth.php...');
    
    fetch('auth.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Response status:', response.status, response.statusText);
        console.log('Response headers:', response.headers);
        
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.text(); // First get as text to see raw response
    })
    .then(text => {
        console.log('Raw response:', text);
        
        try {
            const data = JSON.parse(text);
            console.log('Parsed JSON response:', data);
            
            if (data.success) {
                showNotification('🎉 ' + data.message, 'success');
                setTimeout(() => {
                    window.location.href = 'login.php?message=registered';
                }, 3000);
            } else {
                showNotification('❌ ' + data.message, 'error');
                // Reset button
                registerBtn.innerHTML = originalText;
                registerBtn.disabled = false;
            }
        } catch (e) {
            console.error('JSON parse error:', e);
            console.error('Response that failed to parse:', text);
            showNotification('⚠️ Server returned invalid response. Check console for details.', 'error');
            registerBtn.innerHTML = originalText;
            registerBtn.disabled = false;
        }
    })
    .catch(error => {
        console.error('Fetch error:', error);
        showNotification('⚠️ Network error: ' + error.message, 'error');
        // Reset button
        registerBtn.innerHTML = originalText;
        registerBtn.disabled = false;
    });
});
        // Notification System
        function showNotification(message, type = 'info') {
            // Remove existing notifications
            document.querySelectorAll('.notification').forEach(function(notification) {
                notification.remove();
            });
            
            const notification = document.createElement('div');
            notification.className = 'notification ' + type;
            
            const icon = getNotificationIcon(type);
            notification.innerHTML = `
                <span>${icon} ${message}</span>
                <button class="notification-close">&times;</button>
            `;
            
            // Add click event to close button
            const closeButton = notification.querySelector('.notification-close');
            closeButton.addEventListener('click', function() {
                notification.remove();
            });
            
            document.body.appendChild(notification);
            
            // Auto-remove after 6 seconds (longer for registration)
            setTimeout(function() {
                if (notification.parentElement) {
                    notification.remove();
                }
            }, 6000);
        }

        function getNotificationIcon(type) {
            const icons = {
                'success': '✅',
                'error': '❌',
                'info': 'ℹ️'
            };
            return icons[type] || icons.info;
        }

        // Ripple Effects
        document.addEventListener('click', function(e) {
            const target = e.target;
            if (target.classList.contains('btn') || target.classList.contains('auth-card')) {
                createRippleEffect(target, e);
            }
        });

        function createRippleEffect(element, event) {
            const ripple = document.createElement('span');
            const rect = element.getBoundingClientRect();
            const size = Math.max(rect.width, rect.height);
            const x = event.clientX - rect.left - size / 2;
            const y = event.clientY - rect.top - size / 2;
            
            ripple.style.cssText = `
                position: absolute;
                border-radius: 50%;
                background: rgba(255,255,255,0.6);
                transform: scale(0);
                animation: ripple 0.6s linear;
                width: ${size}px;
                height: ${size}px;
                left: ${x}px;
                top: ${y}px;
                pointer-events: none;
            `;
            
            element.style.position = 'relative';
            element.style.overflow = 'hidden';
            element.appendChild(ripple);
            
            setTimeout(function() {
                ripple.remove();
            }, 600);
        }

        // Focus effects for form inputs
        const inputs = document.querySelectorAll('.form-control');
        inputs.forEach(input => {
            input.addEventListener('focus', function() {
                this.parentElement.classList.add('focused');
            });
            
            input.addEventListener('blur', function() {
                this.parentElement.classList.remove('focused');
            });
        });

        // Check for referral code in URL
        const urlParams = new URLSearchParams(window.location.search);
        const refCode = urlParams.get('ref');
        if (refCode) {
            document.querySelector('input[name="ref_code"]').value = refCode;
            showNotification(`🎁 Referral code applied! You'll get bonus earnings.`, 'success');
        }
    </script>
</body>
</html>