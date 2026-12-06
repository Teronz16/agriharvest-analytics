
<?php
require_once __DIR__ . '/includes/functions.php';

verify_csrf();

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    try {
        $stmt = db()->prepare(
            'SELECT id, name, email, password_hash, role
             FROM users
             WHERE email = ?'
        );

        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {

            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id' => (int) $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role'],
            ];

            flash('success', 'Welcome back, ' . $user['name'] . '!');
            redirect('dashboard.php');

        } else {
            $error = 'Email or password is incorrect.';
        }

    } catch (Throwable $e) {
        $error = 'Could not sign in. Please check your database connection.';
    }
}

$pageTitle = 'Sign In';

require __DIR__ . '/includes/header.php';
?>

<style>
    .login-wrapper {
        max-width: 450px;
        margin: 55px auto;
        padding: 20px;
    }

    .login-card {
        background: #ffffff;
        padding: 35px;
        border-radius: 17px;
        border: 1px solid #e5eee7;
        box-shadow: 0 8px 28px rgba(0,0,0,0.06);
    }

    .login-heading {
        text-align: center;
        margin-bottom: 30px;
    }

    .login-icon {
        font-size: 42px;
        margin-bottom: 12px;
    }

    .login-heading h2 {
        color: #173d2b;
        margin-bottom: 8px;
        font-size: 27px;
    }

    .login-heading p {
        color: #718078;
        font-size: 14px;
        line-height: 1.6;
    }

    .login-group {
        margin-bottom: 20px;
    }

    .login-group label {
        display: block;
        color: #374151;
        font-weight: 600;
        margin-bottom: 8px;
    }

    .login-group input {
        width: 100%;
        padding: 14px;
        border: 1px solid #d1d5db;
        border-radius: 9px;
        font-size: 14px;
        box-sizing: border-box;
    }

    .login-group input:focus {
        outline: none;
        border-color: #238747;
        box-shadow: 0 0 0 3px rgba(35,135,71,0.1);
    }

    .login-button {
        width: 100%;
        padding: 14px;
        border: none;
        border-radius: 9px;
        background: #238747;
        color: #ffffff;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
        transition: 0.2s;
    }

    .login-button:hover {
        background: #176b35;
    }

    .login-error {
        background: #fee2e2;
        color: #991b1b;
        padding: 13px;
        border-radius: 9px;
        margin-bottom: 18px;
        font-size: 14px;
    }

    .login-register {
        text-align: center;
        margin-top: 23px;
        color: #6b7280;
        font-size: 14px;
    }

    .login-register a {
        color: #238747;
        font-weight: 600;
        text-decoration: none;
    }

    @media (max-width: 500px) {
        .login-card {
            padding: 25px 20px;
        }
    }
</style>

<div class="login-wrapper">

    <div class="login-card">

        <div class="login-heading">
            <div class="login-icon">🌱</div>

            <h2>Welcome Back!</h2>

            <p>
                Sign in to your AgriHarvest account
                and access your agricultural marketplace.
            </p>
        </div>

        <?php if ($error): ?>
            <div class="login-error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <?= csrf_field() ?>

            <div class="login-group">
                <label for="email">Email Address</label>

                <input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    value="<?= e($_POST['email'] ?? '') ?>"
                    placeholder="Enter your email"
                >
            </div>

            <div class="login-group">
                <label for="password">Password</label>

                <input
                    id="password"
                    type="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    placeholder="Enter your password"
                >
            </div>

            <button type="submit" class="login-button">
                Sign In
            </button>

        </form>

        <div class="login-register">
            Don't have an account?
            <a href="<?= e(url('register.php')) ?>">
                Create Account
            </a>
        </div>

    </div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
