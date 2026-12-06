
<?php
require_once __DIR__ . '/includes/functions.php';

verify_csrf();

if (current_user()) {
    redirect('dashboard.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if (mb_strlen($name) < 2) {
        $errors[] = 'Please enter your name.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Enter a valid email address.';
    }

    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    if (!$errors) {
        try {
            $stmt = db()->prepare(
                'INSERT INTO users (name, email, password_hash, role)
                 VALUES (?, ?, ?, ?)'
            );

            $stmt->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                'user',
            ]);

            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id' => (int) db()->lastInsertId(),
                'name' => $name,
                'email' => $email,
                'role' => 'user',
            ];

            flash('success', 'Account created successfully. Welcome to AgriHarvest!');
            redirect('dashboard.php');

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = 'That email is already registered.';
            } else {
                $errors[] = 'Could not create account. Check database setup.';
            }
        }
    }
}

$pageTitle = 'Create Account';

require __DIR__ . '/includes/header.php';
?>

<style>
    .register-wrapper {
        max-width: 500px;
        margin: 45px auto;
        padding: 20px;
    }

    .register-card {
        background: #ffffff;
        padding: 35px;
        border-radius: 16px;
        border: 1px solid #e5eee7;
        box-shadow: 0 8px 25px rgba(0,0,0,0.06);
    }

    .register-heading {
        text-align: center;
        margin-bottom: 28px;
    }

    .register-icon {
        font-size: 42px;
        margin-bottom: 10px;
    }

    .register-heading h2 {
        color: #173d2b;
        margin-bottom: 8px;
    }

    .register-heading p {
        color: #718078;
        font-size: 14px;
    }

    .register-group {
        margin-bottom: 20px;
    }

    .register-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: 600;
        color: #374151;
    }

    .register-group input {
        width: 100%;
        padding: 13px;
        border: 1px solid #d1d5db;
        border-radius: 9px;
        box-sizing: border-box;
        font-size: 14px;
    }

    .register-group input:focus {
        outline: none;
        border-color: #238747;
        box-shadow: 0 0 0 3px rgba(35,135,71,0.1);
    }

    .register-help {
        display: block;
        margin-top: 7px;
        color: #89958d;
        font-size: 12px;
    }

    .register-button {
        width: 100%;
        padding: 14px;
        background: #238747;
        color: white;
        border: none;
        border-radius: 9px;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
    }

    .register-button:hover {
        background: #176b35;
    }

    .register-login {
        text-align: center;
        margin-top: 22px;
        color: #6b7280;
        font-size: 14px;
    }

    .register-login a {
        color: #238747;
        font-weight: 600;
        text-decoration: none;
    }

    .register-error {
        background: #fee2e2;
        color: #991b1b;
        padding: 12px;
        border-radius: 8px;
        margin-bottom: 12px;
        font-size: 14px;
    }

    @media (max-width: 500px) {
        .register-card {
            padding: 25px 20px;
        }
    }
</style>

<div class="register-wrapper">

    <div class="register-card">

        <div class="register-heading">
            <div class="register-icon">🌱</div>
            <h2>Create Your Account</h2>
            <p>Join AgriHarvest Analytics and connect with the agricultural marketplace.</p>
        </div>

        <?php foreach ($errors as $error): ?>
            <div class="register-error">
                <?= e($error) ?>
            </div>
        <?php endforeach; ?>

        <form method="POST">

            <?= csrf_field() ?>

            <div class="register-group">
                <label for="name">Full Name</label>
                <input
                    id="name"
                    name="name"
                    type="text"
                    required
                    maxlength="120"
                    value="<?= e($_POST['name'] ?? '') ?>"
                    placeholder="Enter your full name"
                >
            </div>

            <div class="register-group">
                <label for="email">Email Address</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    required
                    value="<?= e($_POST['email'] ?? '') ?>"
                    placeholder="Enter your email"
                >
            </div>

            <div class="register-group">
                <label for="password">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    minlength="8"
                    required
                    placeholder="Create a password"
                >
                <span class="register-help">
                    Use at least 8 characters.
                </span>
            </div>

            <button type="submit" class="register-button">
                Create Account
            </button>

        </form>

        <div class="register-login">
            Already have an account?
            <a href="<?= e(url('login.php')) ?>">Sign In</a>
        </div>

    </div>

</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
