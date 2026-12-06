
<?php
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? APP_NAME;

$user    = current_user();
$isAdmin = ($user['role'] ?? '') === 'admin';
$unread  = ($user && !$isAdmin) ? unread_message_count((int) $user['id']) : 0;

$pendingRes = 0;
if ($user && !$isAdmin) {
    require_once __DIR__ . '/reservation_helpers.php';
    $pendingRes = pending_reservation_count((int) $user['id']);
}

$success = flash('success');
$error   = flash('error');

$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

$navActive = static function (string ...$pages) use ($currentPage): string {
    return in_array($currentPage, $pages, true)
        ? ' aria-current="page" class="is-active"'
        : '';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#173d2b">
    <meta name="description" content="AgriHarvest Analytics - Agricultural Product Price Monitoring and Comparison System.">

    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>

    <style>
        /* =================================
           GLOBAL RESET
        ================================= */

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #ffffff;
            color: #173d2b;
        }

        a {
            text-decoration: none;
        }

        /* =================================
           HEADER / NAVIGATION
        ================================= */

        .topbar {
            width: 100%;
            min-height: 76px;
            padding: 0 6%;
            background: #173d2b;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 25px;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 3px 15px rgba(0, 0, 0, 0.12);
        }

        /* LOGO */

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: #ffffff;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.7px;
            white-space: nowrap;
        }

        .brand-mark {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: #e5f3e8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
        }

        .brand-light {
            color: #8ed5a4;
        }

        /* NAVIGATION LINKS */

        .navlinks {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 7px;
        }

        .navlinks > a {
            color: #e7f0e9;
            font-size: 13px;
            font-weight: 600;
            padding: 11px 13px;
            border-radius: 8px;
            transition: all 0.25s ease;
            white-space: nowrap;
        }

        .navlinks > a:hover {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.12);
        }

        .navlinks > a.is-active {
            color: #a5e5b5;
            background: rgba(255, 255, 255, 0.10);
            font-weight: 700;
        }

        /* USER NAME */

        .nav-user {
            color: #d5e8da;
            font-size: 13px;
            font-weight: 600;
            padding: 8px 10px;
            white-space: nowrap;
        }

        /* SIGN IN / SIGN OUT BUTTON */

        .navlinks > a.nav-cta {
            background: #238b54;
            color: #ffffff;
            padding: 11px 18px;
            border-radius: 8px;
            font-weight: 700;
            margin-left: 5px;
        }

        .navlinks > a.nav-cta:hover {
            background: #2da968;
            transform: translateY(-1px);
        }

        /* UNREAD MESSAGE BADGE */

        .nav-badge {
            display: inline-block;
            min-width: 19px;
            padding: 2px 6px;
            margin-left: 5px;
            border-radius: 999px;
            background: #dc2626;
            color: #ffffff;
            font-size: 11px;
            font-weight: 700;
            line-height: 16px;
            text-align: center;
            vertical-align: middle;
        }

        /* HAMBURGER BUTTON */

        .menu-toggle {
            display: none;
            border: none;
            background: #28563d;
            color: #ffffff;
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 23px;
            cursor: pointer;
        }

        .menu-toggle:hover {
            background: #34734e;
        }

        /* =================================
           MAIN PAGE CONTENT
        ================================= */

        .page-shell {
    width: 100%;
    max-width: 1250px;
    min-height: 70vh;
    margin: 0 auto;
    padding: 32px 25px;
}

        /* ALERT MESSAGES */

        .alert {
            max-width: 1200px;
            margin: 20px auto;
            padding: 14px 18px;
            border-radius: 9px;
            font-size: 14px;
        }

        .alert.success {
            background: #e8f7ed;
            color: #176b39;
            border: 1px solid #bce6ca;
        }

        .alert.error {
            background: #fcecec;
            color: #a52222;
            border: 1px solid #f3c2c2;
        }

        /* =================================
           RESPONSIVE NAVIGATION
        ================================= */

        @media (max-width: 1050px) {

            .topbar {
                padding: 0 4%;
            }

            .brand {
                font-size: 19px;
            }

            .navlinks {
                gap: 2px;
            }

            .navlinks > a {
                font-size: 12px;
                padding: 10px 9px;
            }
        }

        @media (max-width: 850px) {

            .topbar {
                min-height: 70px;
                flex-wrap: wrap;
                padding: 12px 5%;
            }

            .menu-toggle {
                display: block;
            }

            .navlinks {
                display: none;
                width: 100%;
                flex-direction: column;
                align-items: stretch;
                gap: 5px;
                padding: 12px 0 8px;
                border-top: 1px solid rgba(255,255,255,0.15);
            }

            .navlinks.open {
                display: flex;
            }

            .navlinks > a {
                width: 100%;
                padding: 12px 14px;
                font-size: 14px;
            }

            .navlinks > a.nav-cta {
                margin-left: 0;
                text-align: center;
            }

            .nav-user {
                padding: 10px 14px;
            }
        }
    </style>
</head>

<body>

<!-- MAIN NAVIGATION -->

<header class="topbar">

    <a class="brand"
       href="<?= e(BASE_URL) ?>/index.php"
       aria-label="AgriHarvest Analytics Home">

        <span class="brand-mark" aria-hidden="true">🌱</span>

        <span>
            AgriHarvest<span class="brand-light"> Analytics</span>
        </span>

    </a>

    <button
        class="menu-toggle"
        type="button"
        aria-label="Toggle navigation menu"
        aria-expanded="false"
        aria-controls="main-navigation"
        onclick="
            const nav = document.getElementById('main-navigation');
            const expanded = this.getAttribute('aria-expanded') === 'true';

            nav.classList.toggle('open', !expanded);
            this.setAttribute('aria-expanded', String(!expanded));
        "
    >
        <span aria-hidden="true">☰</span>
    </button>

    <nav class="navlinks" id="main-navigation" aria-label="Main navigation">

        <a href="<?= e(BASE_URL) ?>/index.php"<?= $navActive('index.php') ?>>Home</a>

        <a href="<?= e(BASE_URL) ?>/market.php"<?= $navActive('market.php') ?>>Market Prices</a>

        <a href="<?= e(BASE_URL) ?>/products.php"<?= $navActive('products.php') ?>>Products</a>

        <?php if ($user): ?>

            <a href="<?= e(BASE_URL) ?>/dashboard.php"<?= $navActive('dashboard.php') ?>>Dashboard</a>

            <?php if ($isAdmin): ?>

                <a href="<?= e(BASE_URL) ?>/admin/products.php">Manage</a>

                <a href="<?= e(BASE_URL) ?>/admin/messages.php"<?= $navActive('messages.php') ?>>Messages</a>

            <?php else: ?>

                <a href="<?= e(BASE_URL) ?>/my-products.php"<?= $navActive('my-products.php') ?>>My Products</a>

                <a href="<?= e(BASE_URL) ?>/reservations.php"<?= $navActive('reservations.php') ?>>
                    Reservations
                    <?php if ($pendingRes > 0): ?>
                        <span class="nav-badge" aria-label="<?= (int) $pendingRes ?> waiting for approval">
                            <?= $pendingRes > 99 ? '99+' : (int) $pendingRes ?>
                        </span>
                    <?php endif; ?>
                </a>

                <a href="<?= e(BASE_URL) ?>/messages.php"<?= $navActive('messages.php', 'message.php') ?>>
                    Messages
                    <?php if ($unread > 0): ?>
                        <span class="nav-badge" aria-label="<?= (int) $unread ?> unread">
                            <?= $unread > 99 ? '99+' : (int) $unread ?>
                        </span>
                    <?php endif; ?>
                </a>

            <?php endif; ?>

            <span class="nav-user"><?= e($user['name']) ?></span>

            <a class="nav-cta" href="<?= e(BASE_URL) ?>/logout.php">Sign out</a>

        <?php else: ?>

            <a href="<?= e(BASE_URL) ?>/login.php"<?= $navActive('login.php') ?>>Sign in</a>

            <a class="nav-cta" href="<?= e(BASE_URL) ?>/register.php">Create account</a>

        <?php endif; ?>

    </nav>

</header>

<!-- MAIN PAGE CONTENT -->

<main class="page-shell">

    <?php if ($success): ?>
        <div class="alert success" role="status">
            <?= e($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error" role="alert">
            <?= e($error) ?>
        </div>
    <?php endif; ?>
