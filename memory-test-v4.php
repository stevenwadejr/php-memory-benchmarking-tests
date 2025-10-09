<?php
/**
 * Real World PHP Array Conversion Performance Testing Script
 * 
 * Tests various methods of converting comma-separated strings to arrays
 * with comprehensive memory and performance tracking using real data from files.
 */

ini_set('memory_limit', '512M');

require_once __DIR__ . '/ExplodeInt.php';
require_once __DIR__ . '/c-ffi/ExplodeIntC.php';

// Available test methods
$methods = [
    'explode',
    'str_getcsv', 
    'json_decode',
    'preg_split',
    'iterator_to_array',
    'manual_parse',
    'strtok_loop',
    'explode_int_ffi',
    'explode_int_php',
    'explode_int_c_ffi',
];

$methodOptions = implode(', ', $methods);

$helpText = <<<STR
Real World PHP Array Conversion Performance Testing Script

Options:
  -h, --help               Show this help message
  -f, --file               Input file containing comma-separated string (REQUIRED)
  -m, --method             Which method to test. Available: {$methodOptions}, or 'all' for all methods
  -r, --runs               Number of test runs to average (default: 3)
  -i, --isolate            Run each test in isolation (separate process) for accurate peak memory
  -v, --verbose            Show verbose output including individual run results
  -b, --bytes              Output memory values as raw bytes (no unit conversion)

Examples:
  php memory-test-v3.php -f data.txt -m explode
  php memory-test-v3.php --file=ids.txt -m all -r 5 -i
  php memory-test-v3.php -f input.txt --method=json_decode --verbose

STR;

$options = getopt('f:m:r:hivb', ['file:', 'method:', 'runs:', 'help', 'isolate', 'verbose', 'bytes']);

if (isset($options['help']) || isset($options['h'])) {
    echo $helpText . PHP_EOL;
    exit(0);
}

// Parse command line options
$inputFile = $options['f'] ?? $options['file'] ?? null;
$method = $options['m'] ?? $options['method'] ?? null;
$runs = (int) ($options['r'] ?? $options['runs'] ?? 3);
$isolate = isset($options['i']) || isset($options['isolate']);
$verbose = isset($options['v']) || isset($options['verbose']);
$bytesOnly = isset($options['b']) || isset($options['bytes']);

// Validation
if (empty($inputFile)) {
    echo "Error: Input file is required. Use -f or --file to specify the file path.\n";
    exit(1);
}

if (!file_exists($inputFile)) {
    echo "Error: Input file '$inputFile' does not exist.\n";
    exit(1);
}

if (!is_readable($inputFile)) {
    echo "Error: Input file '$inputFile' is not readable.\n";
    exit(1);
}

if (empty($method)) {
    echo "Error: Method is required. Use -h for help.\n";
    exit(1);
}

if ($method !== 'all' && !in_array($method, $methods)) {
    echo "Error: Method '$method' not supported.\n";
    echo "Available methods: $methodOptions\n";
    exit(1);
}

if ($runs <= 0) {
    echo "Error: Runs must be a positive integer.\n";
    exit(1);
}

// Read input file
$idString = file_get_contents($inputFile);
if ($idString === false) {
    echo "Error: Failed to read input file '$inputFile'.\n";
    exit(1);
}

$idString = trim($idString);
if (empty($idString)) {
    echo "Error: Input file '$inputFile' is empty.\n";
    exit(1);
}

// Basic validation for comma-separated data
if (strpos($idString, ',') === false && !is_numeric($idString)) {
    echo "Error: Input file '$inputFile' does not appear to contain valid comma-separated data.\n";
    exit(1);
}



/**
 * Determine if an array contains integers or strings
 */
function getArrayDataType(array $arr): string {
    if (empty($arr)) {
        return 'empty';
    }
    
    $sample = $arr[0];
    return is_int($sample) ? 'integer' : (is_string($sample) ? 'string' : 'mixed');
}

/**
 * Test method: explode()
 */
function test_explode(string $ids): array {
    return explode(',', $ids);
}

/**
 * Test method: str_getcsv()
 */
function test_str_getcsv(string $ids): array {
    return str_getcsv($ids, ',', '"', '\\');
}

/**
 * Test method: json_decode()
 */
function test_json_decode(string $ids): array {
    return json_decode('[' . $ids . ']', true);
}

/**
 * Test method: preg_split()
 */
function test_preg_split(string $ids): array {
    return preg_split('/,/', $ids);
}

/**
 * Test method: iterator_to_array with generator
 */
function test_iterator_to_array(string $ids): array {
    return iterator_to_array(id_generator($ids));
}

/**
 * Generator function for iterator test
 */
function id_generator(string $ids): Generator {
    $size = strlen($ids);
    $pos = 0;

    while ($pos < $size) {
        $end = strpos($ids, ',', $pos);
        if ($end === false) {
            $cur = substr($ids, $pos);
            if (strlen($cur) > 0) {
                yield (int) $cur;
            }
            break;
        }

        $cur = substr($ids, $pos, $end - $pos);
        if (strlen($cur) > 0) {
            yield (int) $cur;
        }

        $pos = $end + 1;
    }
}

/**
 * Test method: manual parsing
 */
function test_manual_parse(string $ids): array {
    $result = [];
    $current = '';
    $len = strlen($ids);
    
    for ($i = 0; $i < $len; $i++) {
        if ($ids[$i] === ',') {
            if ($current !== '') {
                $result[] = (int) $current;
                $current = '';
            }
        } else {
            $current .= $ids[$i];
        }
    }
    
    if ($current !== '') {
        $result[] = (int) $current;
    }
    
    return $result;
}

/**
 * Test method: strtok loop
 */
function test_strtok_loop(string $ids): array {
    $result = [];
    $token = strtok($ids, ',');
    
    while ($token !== false) {
        $result[] = (int) $token;
        $token = strtok(',');
    }
    
    return $result;
}

/**
 * Test method: explode_int_ffi()
 */
function test_explode_int_ffi(string $ids): array {
    return ExplodeInt::getInstance()->explode($ids);
}

/**
 * Test method: explode_int_php()
 */
function test_explode_int_php(string $ids): array {
    return explode_int($ids); 
}

/**
 * Test method: explode_int_c_ffi()
 */
function test_explode_int_c_ffi(string $ids): array {
    return ExplodeIntC::getInstance()->explode($ids);
}


/**
 * Run a single test and collect metrics
 */
function runSingleTest(string $method, string $ids): array {
    // Clear any previous state and reset peak memory
    gc_collect_cycles();
    gc_mem_caches();
    
    // Reset peak memory tracking by getting baseline
    memory_get_peak_usage(true);
    
    $startMemory = memory_get_usage(false); // Use false for more precise measurements
    $startTime = microtime(true);
    
    // Execute the test method
    $functionName = "test_$method";
    $result = $functionName($ids);
    
    $endTime = microtime(true);
    $endMemory = memory_get_usage(false);
    $peakMemory = memory_get_peak_usage(false);
    
    // Calculate result metrics before clearing it
    $resultCount = count($result);
    $dataType = getArrayDataType($result);
    
    // Free the result immediately to prevent interference with future tests
    unset($result);
    gc_collect_cycles();
    
    return [
        'method' => $method,
        'start_memory' => $startMemory,
        'end_memory' => $endMemory,
        'peak_memory' => $peakMemory,
        'memory_used' => $endMemory - $startMemory,
        'execution_time' => ($endTime - $startTime) * 1000, // milliseconds
        'result_count' => $resultCount,
        'data_type' => $dataType
    ];
}

/**
 * Run isolated test in separate process
 */
function runIsolatedTest(string $method, string $inputFile): array {
    $script = __FILE__;
    $command = "php \"$script\" --file=\"$inputFile\" --method=\"$method\" --runs=1";
    
    $output = shell_exec($command);
    if ($output === null) {
        throw new RuntimeException("Failed to run isolated test for $method");
    }
    
    // Parse the JSON output from the isolated run
    $lines = explode("\n", trim($output));
    $jsonLine = end($lines);
    $result = json_decode($jsonLine, true);
    
    if (!$result) {
        throw new RuntimeException("Failed to parse isolated test result for $method");
    }
    
    return $result;
}

/**
 * Format bytes for human reading
 */
function formatBytes(int $bytes): string {
    $units = ['B', 'KB', 'MB', 'GB'];
    $factor = 0;
    $tempBytes = $bytes;
    
    while ($tempBytes >= 1024 && $factor < count($units) - 1) {
        $tempBytes /= 1024;
        $factor++;
    }
    
    return sprintf("%.2f %s", $tempBytes, $units[$factor]);
}

function formatMemory(int $bytes): string {
    global $bytesOnly;
    return $bytesOnly ? (string) $bytes : formatBytes($bytes);
}

/**
 * Format execution time
 */
function formatTime(float $milliseconds): string {
    if ($milliseconds < 1) {
        return sprintf("%.3f ms", $milliseconds);
    } elseif ($milliseconds < 1000) {
        return sprintf("%.2f ms", $milliseconds);
    } else {
        return sprintf("%.2f s", $milliseconds / 1000);
    }
}

/**
 * Calculate statistics from multiple runs
 */
function calculateStats(array $runs): array {
    $keys = ['memory_used', 'execution_time', 'peak_memory'];
    $stats = [];
    
    foreach ($keys as $key) {
        $values = array_column($runs, $key);
        $stats[$key] = [
            'min' => min($values),
            'max' => max($values),
            'avg' => array_sum($values) / count($values),
            'median' => $values[floor(count($values) / 2)] // rough median
        ];
    }
    
    // Copy over non-numeric fields from first run
    $stats['data_type'] = $runs[0]['data_type'];
    $stats['result_count'] = $runs[0]['result_count'];
    
    return $stats;
}

// Main execution
try {
    $testMethods = ($method === 'all') ? $methods : [$method];
    
    echo "Real World PHP Array Conversion Performance Test\n";
    echo str_repeat("=", 60) . "\n";
    echo "Input File: $inputFile\n";
    echo "Test Runs: $runs per method\n";
    echo "Isolation: " . ($isolate ? "ON" : "OFF") . "\n";
    echo "String Size: " . formatMemory(strlen($idString)) . "\n";
    echo str_repeat("-", 60) . "\n\n";
    
    $allResults = [];
    
    foreach ($testMethods as $testMethod) {
        echo "Testing method: $testMethod\n";
        
        $runs_data = [];
        
        for ($run = 1; $run <= $runs; $run++) {
            if ($isolate && $method === 'all') {
                $result = runIsolatedTest($testMethod, $inputFile);
            } else {
                $result = runSingleTest($testMethod, $idString);
            }
            
            $runs_data[] = $result;
            
            if ($verbose) {
                echo "  Run $run: " . formatTime($result['execution_time']) . 
                     " | Memory: " . formatMemory($result['memory_used']) . 
                     " | Peak: " . formatMemory($result['peak_memory']) .
                     " | Type: " . $result['data_type'] . "\n";
            }
        }
        
        if ($runs > 1) {
            $stats = calculateStats($runs_data);
            
            echo "  Results (averaged over $runs runs):\n";
            echo "    Execution Time: " . formatTime($stats['execution_time']['avg']) . 
                 " (min: " . formatTime($stats['execution_time']['min']) . 
                 ", max: " . formatTime($stats['execution_time']['max']) . ")\n";
            echo "    Memory Used:    " . formatMemory($stats['memory_used']['avg']) . 
                 " (min: " . formatMemory($stats['memory_used']['min']) . 
                 ", max: " . formatMemory($stats['memory_used']['max']) . ")\n";
            echo "    Peak Memory:    " . formatMemory($stats['peak_memory']['avg']) . 
                 " (min: " . formatMemory($stats['peak_memory']['min']) . 
                 ", max: " . formatMemory($stats['peak_memory']['max']) . ")\n";

            echo "    Data Type:      " . $stats['data_type'] . "\n";
            echo "    Result Count:   " . number_format($stats['result_count']) . "\n";
            
            $allResults[$testMethod] = $stats;
        } else {
            $result = $runs_data[0];
            echo "  Execution Time: " . formatTime($result['execution_time']) . "\n";
            echo "  Memory Used:    " . formatMemory($result['memory_used']) . "\n";
            echo "  Peak Memory:    " . formatMemory($result['peak_memory']) . "\n";

            echo "  Data Type:      " . $result['data_type'] . "\n";
            echo "  Result Count:   " . number_format($result['result_count']) . "\n";
            
            $allResults[$testMethod] = $result;
        }
        
        echo "\n";
    }
    
    // Summary comparison when testing all methods
    if (count($testMethods) > 1) {
        echo "PERFORMANCE SUMMARY\n";
        echo str_repeat("=", 60) . "\n";
        
        // Sort by execution time
        $sortedByTime = $allResults;
        uasort($sortedByTime, function($a, $b) {
            $timeA = isset($a['execution_time']['avg']) ? $a['execution_time']['avg'] : $a['execution_time'];
            $timeB = isset($b['execution_time']['avg']) ? $b['execution_time']['avg'] : $b['execution_time'];
            return $timeA <=> $timeB;
        });
        
        echo "Fastest to Slowest (Execution Time):\n";
        $rank = 1;
        foreach ($sortedByTime as $method => $data) {
            $time = isset($data['execution_time']['avg']) ? $data['execution_time']['avg'] : $data['execution_time'];
            $dataType = isset($data['data_type']) ? $data['data_type'] : 'unknown';
            echo sprintf("%d. %-20s %s (%s IDs)\n", $rank++, $method, formatTime($time), $dataType);
        }
        
        echo "\n";
        
        // Sort by memory usage
        $sortedByMemory = $allResults;
        uasort($sortedByMemory, function($a, $b) {
            $memA = isset($a['memory_used']['avg']) ? $a['memory_used']['avg'] : $a['memory_used'];
            $memB = isset($b['memory_used']['avg']) ? $b['memory_used']['avg'] : $b['memory_used'];
            return $memA <=> $memB;
        });
        
        echo "Most to Least Memory Efficient:\n";
        $rank = 1;
        foreach ($sortedByMemory as $method => $data) {
            $memory = isset($data['memory_used']['avg']) ? $data['memory_used']['avg'] : $data['memory_used'];
            $dataType = isset($data['data_type']) ? $data['data_type'] : 'unknown';
            echo sprintf("%d. %-20s %s (%s IDs)\n", $rank++, $method, formatMemory($memory), $dataType);
        }
        
        echo "\n";
        
        // Sort by peak memory usage
        $sortedByPeakMemory = $allResults;
        uasort($sortedByPeakMemory, function($a, $b) {
            $peakA = isset($a['peak_memory']['avg']) ? $a['peak_memory']['avg'] : $a['peak_memory'];
            $peakB = isset($b['peak_memory']['avg']) ? $b['peak_memory']['avg'] : $b['peak_memory'];
            return $peakA <=> $peakB;
        });
        
        echo "Lowest to Highest Peak Memory Usage:\n";
        $rank = 1;
        foreach ($sortedByPeakMemory as $method => $data) {
            $peak = isset($data['peak_memory']['avg']) ? $data['peak_memory']['avg'] : $data['peak_memory'];
            $dataType = isset($data['data_type']) ? $data['data_type'] : 'unknown';
            echo sprintf("%d. %-20s %s (%s IDs)\n", $rank++, $method, formatMemory($peak), $dataType);
        }
    }
    
    // Output raw data for isolated runs (for parsing by parent process)
    if ($method !== 'all' && $runs === 1) {
        echo "\n" . json_encode($allResults[$method]) . "\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
