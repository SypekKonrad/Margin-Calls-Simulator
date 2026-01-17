<?php session_start(); ?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Margin Calls Simulator</title>
    <link rel="stylesheet" href="styles/style.css">
</head>
<body>
    <?php include 'components/navbar.php'; ?>

    <main>
        <div class="content">
            
            <h1>Investment Simulation Platform</h1>
            <p class="description">
                A hands-on learning environment for understanding investment principles through simulated trading. 
                Practice portfolio management, analyze market trends, and track performance using virtual currency 
                in a risk-free setting.
            </p>

            <a href="platform/dashboard.php" class="cta">Enter App</a>

            <section class="features">
                <h2>Platform Features</h2>
                <ul>
                    <li>Virtual portfolio management with customizable starting capital</li>
                    <li>Real-time market price simulation for stocks and cryptocurrencies</li>
                    <li>Complete transaction history and order tracking</li>
                    <li>Performance metrics and portfolio analysis tools</li>
                </ul>
            </section>

        </div>
    </main>

        <?php include 'components/footer.php'; ?>

</body>
</html>