
</main>

<footer class="footer">

    <style>
        /* =================================
           AGRIHARVEST FOOTER
        ================================= */

        .footer {
            background: #173d2b;
            color: #ffffff;
            padding: 50px 7% 20px;
            margin-top: 60px;
            font-family: 'Segoe UI', Arial, sans-serif;
        }

        .footer-container {
            max-width: 1250px;
            margin: auto;
            display: grid;
            grid-template-columns: 1.5fr 1fr 1fr;
            gap: 45px;
            padding-bottom: 35px;
        }

        /* BRAND */

        .footer-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 16px;
        }

        .footer-logo {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            background: #e5f3e8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .footer-brand strong {
            font-size: 21px;
            font-weight: 800;
        }

        .footer-brand span {
            color: #8ed5a4;
        }

        .footer-description {
            color: #cbded0;
            font-size: 14px;
            line-height: 1.8;
            max-width: 340px;
        }

        /* FOOTER HEADINGS */

        .footer h3 {
            color: #ffffff;
            font-size: 15px;
            margin-bottom: 18px;
            font-weight: 700;
        }

        /* QUICK LINKS */

        .footer-links {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .footer-links a {
            color: #cbded0;
            font-size: 14px;
            text-decoration: none;
            transition: 0.25s;
            width: fit-content;
        }

        .footer-links a:hover {
            color: #8ed5a4;
            padding-left: 5px;
        }

        /* SOCIAL MEDIA */

        .footer-socials {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .footer-socials a {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #28563d;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.25s ease;
        }

        .footer-socials a:hover {
            background: #238b54;
            transform: translateY(-4px);
        }

        /* BOTTOM COPYRIGHT */

        .footer-bottom {
            max-width: 1250px;
            margin: auto;
            padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,0.15);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
        }

        .footer-bottom p {
            color: #b8cdbd;
            font-size: 12px;
        }

        .footer-bottom .footer-note {
            color: #8ed5a4;
        }

        /* RESPONSIVE */

        @media (max-width: 768px) {

            .footer {
                padding: 40px 6% 20px;
            }

            .footer-container {
                grid-template-columns: 1fr 1fr;
                gap: 30px;
            }

            .footer-about {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 480px) {

            .footer-container {
                grid-template-columns: 1fr;
                gap: 28px;
            }

            .footer-about {
                grid-column: auto;
            }

            .footer-bottom {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>

    <div class="footer-container">

        <!-- BRAND / DESCRIPTION -->

        <div class="footer-about">

            <div class="footer-brand">
                <div class="footer-logo">🌱</div>

                <strong>
                    AgriHarvest <span>Analytics</span>
                </strong>
            </div>

            <p class="footer-description">
                Clearer market insights for stronger agricultural
                decisions. Monitor agricultural product prices,
                compare markets, and make smarter decisions.
            </p>

        </div>

        <!-- QUICK LINKS -->

        <div class="footer-section">

            <h3>Quick Links</h3>

            <div class="footer-links">

                <a href="<?= e(BASE_URL) ?>/index.php">Home</a>

                <a href="<?= e(BASE_URL) ?>/market.php">Market Prices</a>

                <a href="<?= e(BASE_URL) ?>/products.php">Products</a>

                <a href="<?= e(BASE_URL) ?>/login.php">Sign In</a>

            </div>

        </div>

        <!-- SOCIAL MEDIA -->

        <div class="footer-section">

            <h3>Follow Us</h3>

            <div class="footer-socials">

                <!-- Replace # with your actual Facebook link -->
                <a href="#"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="Facebook"
                   title="Facebook">
                    f
                </a>

                <!-- Replace # with your actual YouTube link -->
                <a href="#"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="YouTube"
                   title="YouTube">
                    ▶
                </a>

                <!-- Replace # with your actual TikTok link -->
                <a href="#"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="TikTok"
                   title="TikTok">
                    ♪
                </a>

            </div>

            <p style="color:#cbded0; font-size:13px; margin-top:15px;">
                Stay connected with us.
            </p>

        </div>

    </div>

    <!-- COPYRIGHT -->

    <div class="footer-bottom">

        <p>
            © <?= date('Y') ?> AgriHarvest Analytics.
            All Rights Reserved.
        </p>

        <p class="footer-note">
            Agricultural Product Price Monitoring and Comparison System
        </p>

    </div>

</footer>

<script src="<?= e(BASE_URL) ?>/assets/js/main.js"></script>

</body>
</html>
