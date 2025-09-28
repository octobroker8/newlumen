<?php
/**
 * Backend PHP para gerar dados OHLC simulados
 * Simula comportamento de exchange como Binance
 * Gera dados históricos e em tempo real
 */

// Headers para CORS e JSON
header('Content-Type: application/json; charset=utf-t');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

// Responder a requisições OPTIONS (preflight)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Configurações
$SYMBOLS = [
    // Cripto
    'BTCUSDT' => ['base_price' => 68000, 'volatility' => 0.02, 'decimals' => 2],
    'ETHUSDT' => ['base_price' => 3500, 'volatility' => 0.025, 'decimals' => 2],
    'ADAUSDT' => ['base_price' => 0.45, 'volatility' => 0.03, 'decimals' => 4],
    'BNBUSDT' => ['base_price' => 600, 'volatility' => 0.02, 'decimals' => 2],
    'SOLUSDT' => ['base_price' => 165, 'volatility' => 0.035, 'decimals' => 2],
    // Forex
    'EURUSD' => ['base_price' => 1.08500, 'volatility' => 0.005, 'decimals' => 5],
    'GBPUSD' => ['base_price' => 1.27300, 'volatility' => 0.006, 'decimals' => 5],
    'USDJPY' => ['base_price' => 157.200, 'volatility' => 0.007, 'decimals' => 3],
    'AUDCAD' => ['base_price' => 0.91200, 'volatility' => 0.008, 'decimals' => 5],
];

// Parâmetros da requisição
$symbol = strtoupper($_GET['symbol'] ?? 'AUDCAD');
$type = $_GET['type'] ?? 'history';
$limit = min(max((int)($_GET['limit'] ?? 300), 10), 2000);
$interval = $_GET['interval'] ?? '1m';

// Verificar se o símbolo é suportado
if (!isset($SYMBOLS[$symbol])) {
    http_response_code(400);
    echo json_encode(['error' => 'Símbolo não suportado']);
    exit;
}

$config = $SYMBOLS[$symbol];
$decimals = $config['decimals'];

/**
 * Gera um preço baseado no anterior com variação realística
 */
function generatePrice($previousPrice, $volatility, $decimals, $trend = 0) {
    $randomChange = (mt_rand() / mt_getrandmax() - 0.5) * 2 * $volatility;
    $trendFactor = $trend * 0.001;
    $newPrice = $previousPrice * (1 + $randomChange + $trendFactor);
    return round($newPrice, $decimals);
}

/**
 * Gera dados OHLC para um período
 */
function generateOHLC($openPrice, $volatility, $decimals, $timestamp) {
    $open = $openPrice;
    
    $prices = [$open];
    for ($i = 0; $i < 4; $i++) { // Gera 5 preços para mais variação
        $prices[] = generatePrice(end($prices), $volatility * 0.5, $decimals);
    }
    $close = end($prices);
    
    $high = max($prices);
    $low = min($prices);
    
    $high = max($high, $open, $close);
    $low = min($low, $open, $close);
    
    return [
        'timestamp' => $timestamp,
        'open' => round($open, $decimals),
        'high' => round($high, $decimals),
        'low' => round($low, $decimals),
        'close' => round($close, $decimals),
        'volume' => mt_rand(100, 10000) / 100
    ];
}

/**
 * Converte intervalo para segundos
 */
function intervalToSeconds($interval) {
    $map = [
        '1m' => 60, '3m' => 180, '5m' => 300, '15m' => 900, '30m' => 1800,
        '1h' => 3600, '2h' => 7200, '4h' => 14400, '1d' => 86400
    ];
    return $map[$interval] ?? 60;
}

/**
 * Gera seed baseado no timestamp para consistência
 */
function generateSeed($timestamp, $symbol) {
    return crc32($symbol . floor($timestamp / 3600)); // Muda a cada hora
}

if ($type === 'history') {
    $intervalSeconds = intervalToSeconds($interval);
    $now = time();
    $startTime = $now - ($limit * $intervalSeconds);
    
    $data = [];
    $currentPrice = $config['base_price'];
    
    mt_srand(generateSeed($now, $symbol . 'overall'));
    $overallTrend = (mt_rand() / mt_getrandmax() - 0.5) * 2;
    
    for ($i = 0; $i < $limit; $i++) {
        $timestamp = $startTime + ($i * $intervalSeconds);
        mt_srand(generateSeed($timestamp, $symbol));
        
        $localTrend = sin($i / 20) * 0.5;
        $trend = $overallTrend + $localTrend;
        
        $candle = generateOHLC($currentPrice, $config['volatility'], $decimals, $timestamp);
        $data[] = $candle;
        
        $currentPrice = $candle['close'];
    }
    
    echo json_encode($data);
    
} elseif ($type === 'realtime') {
    $now = time();
    $intervalSeconds = intervalToSeconds($interval);
    
    $currentCandleTime = floor($now / $intervalSeconds) * $intervalSeconds;
    
    mt_srand(generateSeed($currentCandleTime, $symbol));
    
    $timeBasedVariation = sin($now / 60) * $config['volatility'] * 0.1;
    $lastPrice_file = sys_get_temp_dir() . '/last_price_' . $symbol . '.tmp';
    
    $lastPrice = file_exists($lastPrice_file) ? (float)file_get_contents($lastPrice_file) : $config['base_price'];

    $newPrice = generatePrice($lastPrice, $config['volatility'] * 0.2, $decimals, sin($now/10));
    
    $candle = generateOHLC($newPrice, $config['volatility'], $decimals, $currentCandleTime);

    // Salva o último preço de fechamento para a próxima requisição
    file_put_contents($lastPrice_file, $candle['close']);
    
    // Para tempo real, o timestamp deve ser em milissegundos
    $candle['timestamp'] = $currentCandleTime * 1000;
    
    echo json_encode($candle);
    
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Tipo de requisição inválido']);
}
?>