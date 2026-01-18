<?php 
session_start();
require_once '../config.php';

// Check if user is logged in
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login.php');
    exit();
}

// Check if user is not admin
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: ../admin/panel.php');
    exit();
}

$search_results = [];
$error = '';
$search_query = '';

// Yahoo Finance API function
function fetchYahooQuote($symbol) {
    $symbol = strtoupper(trim($symbol));
    $url = "https://query1.finance.yahoo.com/v8/finance/chart/" . urlencode($symbol);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code !== 200 || !$response) {
        return null;
    }
    
    $data = json_decode($response, true);
    
    if (!isset($data['chart']['result'][0])) {
        return null;
    }
    
    $result = $data['chart']['result'][0];
    $meta = $result['meta'];
    
    // Get price - try multiple fields
    $price = $meta['regularMarketPrice'] ?? $meta['previousClose'] ?? 0;
    
    // If price is still 0, try from indicators
    if ($price == 0 && isset($result['indicators']['quote'][0]['close'])) {
        $closes = array_filter($result['indicators']['quote'][0]['close']);
        $price = !empty($closes) ? end($closes) : 0;
    }
    
    // Determine instrument type
    $type = 'stock'; // default
    if (strpos($symbol, '-USD') !== false || strpos($symbol, 'BTC') !== false || strpos($symbol, 'ETH') !== false) {
        $type = 'crypto';
    } elseif (strpos($meta['instrumentType'] ?? '', 'ETF') !== false) {
        $type = 'etf';
    }
    
    $currency = $meta['currency'] ?? 'USD';
    
    return [
        'symbol' => $symbol,
        'name' => $meta['longName'] ?? $meta['shortName'] ?? $symbol,
        'price' => $price,
        'type' => $type,
        'currency' => $currency,
        'exchange' => $meta['exchangeName'] ?? 'Unknown'
    ];
}

// Handle search
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['search'])) {
    $search_query = trim($_POST['symbol']);
    
    if (empty($search_query)) {
        $error = 'Please enter a symbol to search.';
    } else {
        $quote = fetchYahooQuote($search_query);
        
        if ($quote) {
            $search_results[] = $quote;
        } else {
            $error = "No results found for '{$search_query}'. Please check the symbol and try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Trade - Margin Calls Simulator</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">

</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main class="trade-page">
    <div class="page-header">
        <h1>Start Trading</h1>
        <p>Search for stocks, ETFs, or cryptocurrencies to trade</p>
    </div>

    <div class="search-section">
        <h2>Search Instruments</h2>
        <form method="POST" class="search-form">
            <input 
                type="text" 
                name="symbol" 
                class="search-input" 
                placeholder="Enter symbol (e.g., AAPL, TSLA, BTC-USD)"
                value="<?php echo htmlspecialchars($search_query); ?>"
                required
            >
            <button type="submit" name="search" class="search-btn">Search</button>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="error-message">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($search_results)): ?>
        <div class="results-section">
            <h3>Search Results</h3>
            <?php foreach ($search_results as $instrument): ?>
                <div class="instrument-card" onclick="window.location.href='instrument.php?symbol=<?php echo urlencode($instrument['symbol']); ?>'">
                    <div class="instrument-info">
                        <div class="instrument-symbol"><?php echo htmlspecialchars($instrument['symbol']); ?></div>
                        <div class="instrument-name"><?php echo htmlspecialchars($instrument['name']); ?></div>
                        <div class="instrument-meta">
                            <span class="badge badge-<?php echo $instrument['type']; ?>">
                                <?php echo strtoupper($instrument['type']); ?>
                            </span>
                            <span><?php echo htmlspecialchars($instrument['exchange']); ?></span>
                        </div>
                    </div>
                    <div class="instrument-price">
                        <div class="price-value">
                            <?php 
                            if ($instrument['currency'] === 'USD') {
                                echo '$' . number_format($instrument['price'], 2);
                            } else {
                                echo htmlspecialchars($instrument['currency']) . ' ' . number_format($instrument['price'], 2);
                            }
                            ?>
                        </div>
                        <div class="price-currency"><?php echo htmlspecialchars($instrument['currency']); ?></div>
                    </div>
                    <a href="instrument.php?symbol=<?php echo urlencode($instrument['symbol']); ?>" class="view-btn" onclick="event.stopPropagation();">
                        View &amp; Trade →
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php elseif ($_SERVER['REQUEST_METHOD'] === 'POST'): ?>
    <?php else: ?>
        <div class="empty-state">
            <p style="font-size: 18px; font-weight: 600; margin-bottom: 10px;">Search for an instrument to get started</p>
            <p>Enter a stock symbol, ETF, or cryptocurrency to see current prices and start trading</p>
        </div>
    <?php endif; ?>
</main>
<?php include COMPONENTS_PATH . 'footer.php'; ?>
</body>