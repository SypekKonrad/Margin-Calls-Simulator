<?php session_start(); ?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Project Documentation - Margin Calls Simulator</title>
    <link rel="stylesheet" href="styles/style.css">

</head>
<body>

     <?php include 'components/navbar.php'; ?>

    <main>
        <div class="doc-content">
            
            <h1>Project Documentation</h1>

            <section>
                <h2>Business Problem Description</h2>
                <p>
                    The main goal of the application is to educate users about finance through a realistic investment 
                    simulation: price changes, portfolio management, transaction history, and performance tracking. 
                    The system replicates the key features of brokerage platforms such as XTB or Revolut, but without 
                    real money and legal restrictions.
                </p>
            </section>

            <section>
                <h2>System Scope</h2>
                <p>
                    Upon registration, the user receives a specified amount of virtual starting capital (e.g., $10,000). 
                    They can browse available financial instruments, analyze their prices, and place buy or sell orders. 
                    The application stores transaction history, current portfolio status, and generates daily, monthly, 
                    and yearly reports on profits and losses.
                </p>
                <p>The system allows, among other things:</p>
                <ul>
                    <li>Buying and selling financial instruments based on current prices</li>
                    <li>Monitoring portfolio value</li>
                    <li>Viewing transaction history</li>
                    <li>Browsing dynamically updated instrument prices</li>
                    <li>Generating reports on investment performance</li>
                </ul>
            </section>

            <section>
                <h2>User Roles in the System</h2>
                <p>There are two main roles in the system:</p>
                
                <h3>1. User</h3>
                <ul>
                    <li>Creates an account</li>
                    <li>Makes virtual investments</li>
                    <li>Views history and reports</li>
                    <li>Manages their profile</li>
                </ul>

                <h3>2. Administrator</h3>
                <ul>
                    <li>Manages the list of instruments</li>
                    <li>Can reset a user's portfolio</li>
                    <li>Oversees data accuracy</li>
                    <li>Generates global summaries</li>
                </ul>
            </section>

            <section>
                <h2>Information Stored in the System</h2>

                <h3>User Data</h3>
                <ul>
                    <li>First and last name</li>
                    <li>Email</li>
                    <li>Password (hashed)</li>
                    <li>Available balance</li>
                    <li>Account creation date</li>
                </ul>

                <h3>Financial Instruments</h3>
                <ul>
                    <li>Instrument name</li>
                    <li>Type (stock / ETF / cryptocurrency)</li>
                    <li>Ticker symbol (e.g., AAPL, BTC)</li>
                    <li>Current price</li>
                </ul>

                <h3>Transactions</h3>
                <ul>
                    <li>User places a buy or sell order</li>
                    <li>Number of units</li>
                    <li>Price at the time of transaction</li>
                    <li>Transaction value</li>
                </ul>

                <h3>User Portfolio</h3>
                <ul>
                    <li>Number of units of a given instrument held</li>
                    <li>Average purchase price</li>
                    <li>Current position value</li>
                </ul>

                <h3>Price History</h3>
                <ul>
                    <li>The system stores instrument prices for each day</li>
                    <li>This allows generating reports and simulating market changes</li>
                </ul>
            </section>

            <section>
                <h2>Investment Workflow in the System</h2>
                <ol>
                    <li>The user logs into the system</li>
                    <li>Selects a financial instrument</li>
                    <li>Checks its current price and price history</li>
                    <li>Places an order:
                        <ul>
                            <li>Specifies the number of units</li>
                            <li>The system checks if the user has sufficient funds (for buying)</li>
                            <li>The system updates the portfolio and account balance</li>
                        </ul>
                    </li>
                    <li>In the case of selling, the system:
                        <ul>
                            <li>Checks if the user owns the instrument in the portfolio</li>
                            <li>Updates the number of units and adds funds to the balance</li>
                        </ul>
                    </li>
                    <li>The transaction is saved in the database</li>
                    <li>The user can generate a performance report</li>
                </ol>
            </section>

            <section>
                <h2>Database Schema</h2>

                <div class="table-section">
                    <div class="table-title">TABLE: roles</div>
                    <div class="table-fields">
                        <p>id_role INT PK AI</p>
                        <p>name VARCHAR(50)</p>
                        <p>description VARCHAR(255)</p>
                    </div>
                </div>

                <div class="table-section">
                    <div class="table-title">TABLE: users</div>
                    <div class="table-fields">
                        <p>id_user INT PK AI</p>
                        <p>id_role INT FK → roles.id_role</p>
                        <p>name VARCHAR(100)</p>
                        <p>email VARCHAR(100) UNIQUE</p>
                        <p>password_hash VARCHAR(255)</p>
                        <p>balance DECIMAL(15,2)</p>
                        <p>created_at DATETIME</p>
                    </div>
                </div>

                <div class="table-section">
                    <div class="table-title">TABLE: instruments</div>
                    <div class="table-fields">
                        <p>id_instr INT PK AI</p>
                        <p>symbol VARCHAR(10)</p>
                        <p>name VARCHAR(100)</p>
                        <p>type ENUM('stock','etf','crypto')</p>
                        <p>current_price DECIMAL(15,4)</p>
                    </div>
                </div>

                <div class="table-section">
                    <div class="table-title">TABLE: price_history</div>
                    <div class="table-fields">
                        <p>id_price INT PK AI</p>
                        <p>id_instr INT FK → instruments.id_instr</p>
                        <p>price DECIMAL(15,4)</p>
                        <p>recorded_at DATETIME</p>
                    </div>
                </div>

                <div class="table-section">
                    <div class="table-title">TABLE: portfolio</div>
                    <div class="table-fields">
                        <p>id_portfolio INT PK AI</p>
                        <p>id_user INT FK → users.id_user</p>
                        <p>id_instr INT FK → instruments.id_instr</p>
                        <p>quantity DECIMAL(15,4)</p>
                        <p>avg_price DECIMAL(15,4)</p>
                    </div>
                </div>

                <div class="table-section">
                    <div class="table-title">TABLE: orders</div>
                    <div class="table-fields">
                        <p>id_order INT PK AI</p>
                        <p>id_user INT FK → users.id_user</p>
                        <p>id_instr INT FK → instruments.id_instr</p>
                        <p>type ENUM('buy','sell')</p>
                        <p>quantity DECIMAL(15,4)</p>
                        <p>status ENUM('pending','completed','cancelled')</p>
                        <p>created_at DATETIME</p>
                    </div>
                </div>

                <div class="table-section">
                    <div class="table-title">TABLE: transactions</div>
                    <div class="table-fields">
                        <p>id_trans INT PK AI</p>
                        <p>id_order INT FK → orders.id_order</p>
                        <p>id_user INT FK → users.id_user</p>
                        <p>id_instr INT FK → instruments.id_instr</p>
                        <p>type ENUM('buy','sell')</p>
                        <p>quantity DECIMAL(15,4)</p>
                        <p>price DECIMAL(15,4)</p>
                        <p>total_value DECIMAL(15,2)</p>
                        <p>created_at DATETIME</p>
                    </div>
                </div>

                <div class="table-section">
                    <div class="table-title">TABLE: reports</div>
                    <div class="table-fields">
                        <p>id_report INT PK AI</p>
                        <p>id_user INT FK → users.id_user</p>
                        <p>type ENUM('daily','monthly','yearly')</p>
                        <p>period_from DATE</p>
                        <p>period_to DATE</p>
                        <p>profit DECIMAL(15,2)</p>
                        <p>generated_at DATETIME</p>
                    </div>
                </div>

            </section>

        </div>
    </main>

 <?php include 'components/footer.php'; ?>

</body>
</html>