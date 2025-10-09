<?php
/**
 * Loop Performance Benchmark Script
 * 
 * Proves that loop iteration speed is similar between arrays and generators,
 * but memory usage differs significantly during setup phase.
 * 
 * Tests the hypothesis: Loop performance is consistent regardless of data structure,
 * but memory footprint varies dramatically between full arrays vs generators.
 */

ini_set('memory_limit', '512M');

// Load the explode_int_generator extension if available
$extensionPath = __DIR__ . '/explode-int-generator/modules/explode_int_generator.so';
if (!extension_loaded('explode_int_generator')) {
    if (file_exists($extensionPath)) {
        // Try to load the extension
        $loaded = false;
        if (function_exists('dl')) {
            $loaded = @dl($extensionPath) || @dl('explode_int_generator.so');
        }
        
        if (!$loaded) {
            echo "Warning: Could not load explode_int_generator extension. The test_explode_int_generator method will not be available.\n";
            echo "Extension path: $extensionPath\n";
            echo "Note: You may need to load this extension manually or ensure it's compiled correctly.\n\n";
        }
    } else {
        echo "Info: explode_int_generator extension not found at $extensionPath\n";
        echo "The test_explode_int_generator method will not be available unless the extension is loaded manually.\n\n";
    }
}

$options = getopt('f:m:', ['file:', 'method:']);
$inputFile = $options['f'] ?? $options['file'] ?? null;
$singleMethod = $options['m'] ?? $options['method'] ?? null;

// Validation
if (empty($inputFile)) {
    echo "Error: Input file is required. Use -f or --file to specify the file path.\n";
    echo "Usage: php " . basename(__FILE__) . " -f <file> [-m <method>]\n";
    echo "  -f, --file    Input file containing comma-separated IDs\n";
    echo "  -m, --method  Run single method (test_explode, id_generator, or test_explode_int_generator) - used internally\n";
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

function test_explode(string $ids) {
    return explode(',', $ids);
}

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

function test_explode_int_generator(string $ids): Iterator {
    return explode_int_generator($ids);
    // if (!function_exists('explode_int_generator')) {
    //     throw new RuntimeException('explode_int_generator function is not available. Please ensure the explode_int_generator extension is loaded.');
    // }
    // // Call the extension function dynamically to avoid linting errors
    // return call_user_func('explode_int_generator', $ids);
}

function runBenchmarkTest(string $method, string $ids): array {
    // Clear any previous state
    gc_collect_cycles();
    gc_mem_caches();

    $startingMemory = memory_get_usage(false);
    $startingPeakMemory = memory_get_peak_usage(false);
    
    // Setup phase - create array or generator
    $data = $method($ids);
    
    // Loop phase - iterate and perform simple operation
    $sum = 0;
    $count = 0;
    
    $beforeLoopTime = microtime(true);
    foreach ($data as $id) {
        $sum += $id; // Simple operation to ensure loop executes
        $count++;
    }
    $afterLoopTime = microtime(true);
    $afterLoopMemory = memory_get_usage(false);
    $peakMemory = memory_get_peak_usage(false);
    
    // Clean up
    unset($data);
    gc_collect_cycles();
    
    return [
        'method' => $method,
        'loop_time' => ($afterLoopTime - $beforeLoopTime) * 1000, // ms
        'peak_memory' => $peakMemory,
        'starting_peak_memory' => $startingPeakMemory,
        'conversion_peak_memory' => $peakMemory - $startingPeakMemory,
        'memory_used' => $afterLoopMemory - $startingMemory,
    ];
}

/**
 * Calculate percentage difference between two values
 */
function calculatePercentageDifference(float $value1, float $value2): float {
    if ($value2 == 0) {
        return 0;
    }
    return (($value1 - $value2) / $value2) * 100;
}

/**
 * Display performance comparisons between methods
 */
function displayComparisons(array $explodeResults, array $generatorResults): void {
    echo "=== PERFORMANCE COMPARISON ===\n\n";
    
    // Calculate percentage differences
    $timeDiff = calculatePercentageDifference($explodeResults['loop_time'], $generatorResults['loop_time']);
    $memoryDiff = calculatePercentageDifference($explodeResults['memory_used'], $generatorResults['memory_used']);
    $conversionPeakDiff = calculatePercentageDifference($explodeResults['conversion_peak_memory'], $generatorResults['conversion_peak_memory']);
    
    // Display explode vs generator comparison
    echo "test_explode vs id_generator:\n";
    if ($timeDiff > 0) {
        echo sprintf("  • test_explode is %.1f%% SLOWER than id_generator", abs($timeDiff));
    } elseif ($timeDiff < 0) {
        echo sprintf("  • test_explode is %.1f%% FASTER than id_generator", abs($timeDiff));
    } else {
        echo "  • test_explode has similar execution time to id_generator";
    }
    
    if ($memoryDiff > 0) {
        echo sprintf(" but uses %.1f%% MORE memory", abs($memoryDiff));
    } elseif ($memoryDiff < 0) {
        echo sprintf(" and uses %.1f%% LESS memory", abs($memoryDiff));
    } else {
        echo " with similar memory usage";
    }
    
    if ($conversionPeakDiff > 0) {
        echo sprintf(" and %.1f%% MORE conversion peak memory\n", abs($conversionPeakDiff));
    } elseif ($conversionPeakDiff < 0) {
        echo sprintf(" and %.1f%% LESS conversion peak memory\n", abs($conversionPeakDiff));
    } else {
        echo " with similar conversion peak memory\n";
    }
    
    echo "\n";
    
    // Display generator vs explode comparison (inverse)
    echo "id_generator vs test_explode:\n";
    if ($timeDiff < 0) {
        echo sprintf("  • id_generator is %.1f%% SLOWER than test_explode", abs($timeDiff));
    } elseif ($timeDiff > 0) {
        echo sprintf("  • id_generator is %.1f%% FASTER than test_explode", abs($timeDiff));
    } else {
        echo "  • id_generator has similar execution time to test_explode";
    }
    
    if ($memoryDiff < 0) {
        echo sprintf(" but uses %.1f%% MORE memory", abs($memoryDiff));
    } elseif ($memoryDiff > 0) {
        echo sprintf(" and uses %.1f%% LESS memory", abs($memoryDiff));
    } else {
        echo " with similar memory usage";
    }
    
    if ($conversionPeakDiff < 0) {
        echo sprintf(" and %.1f%% MORE conversion peak memory\n", abs($conversionPeakDiff));
    } elseif ($conversionPeakDiff > 0) {
        echo sprintf(" and %.1f%% LESS conversion peak memory\n", abs($conversionPeakDiff));
    } else {
        echo " with similar conversion peak memory\n";
    }
    
    echo "\n";
    
    // Summary with raw numbers
    echo "Raw differences:\n";
    echo sprintf("  • Time: %.3f ms vs %.3f ms (difference: %.3f ms)\n", 
                 $explodeResults['loop_time'], $generatorResults['loop_time'], 
                 $explodeResults['loop_time'] - $generatorResults['loop_time']);
    echo sprintf("  • Memory Used: %s vs %s (difference: %s)\n", 
                 formatBytes($explodeResults['memory_used']), formatBytes($generatorResults['memory_used']),
                 formatBytes(abs($explodeResults['memory_used'] - $generatorResults['memory_used'])));
    echo sprintf("  • Peak Memory: %s vs %s (difference: %s)\n", 
                 formatBytes($explodeResults['peak_memory']), formatBytes($generatorResults['peak_memory']),
                 formatBytes(abs($explodeResults['peak_memory'] - $generatorResults['peak_memory'])));
    echo sprintf("  • Conversion Peak Memory: %s vs %s (difference: %s)\n", 
                 formatBytes($explodeResults['conversion_peak_memory']), formatBytes($generatorResults['conversion_peak_memory']),
                 formatBytes(abs($explodeResults['conversion_peak_memory'] - $generatorResults['conversion_peak_memory'])));
    echo sprintf("  • Starting Peak Memory: %s vs %s\n", 
                 formatBytes($explodeResults['starting_peak_memory']), formatBytes($generatorResults['starting_peak_memory']));
}

// If running in single method mode (called as subprocess)
if (!empty($singleMethod)) {
    if (!in_array($singleMethod, ['test_explode', 'id_generator', 'test_explode_int_generator'])) {
        echo "Error: Invalid method '$singleMethod'. Valid methods: test_explode, id_generator, test_explode_int_generator\n";
        exit(1);
    }
    
    $results = runBenchmarkTest($singleMethod, $idString);
    echo json_encode($results) . "\n";
    exit(0);
}

// Main mode - run each test in separate process
$scriptPath = __FILE__;
$methods = ['test_explode', 'id_generator', 'test_explode_int_generator'];
$allResults = [];

echo "Running isolated benchmark tests...\n\n";

foreach ($methods as $method) {
    // Skip test_explode_int_generator if the function is not available
    if ($method === 'test_explode_int_generator' && !function_exists('explode_int_generator')) {
        echo "Skipping $method test - explode_int_generator function not available\n\n";
        continue;
    }
    
    echo "Running $method test in isolated process...\n";
    
    $command = "php " . escapeshellarg($scriptPath) . " -f " . escapeshellarg($inputFile) . " -m " . escapeshellarg($method);
    $output = shell_exec($command);
    
    if ($output === null) {
        echo "Error: Failed to execute test for method '$method'\n";
        continue;
    }
    
    $results = json_decode(trim($output), true);
    
    if ($results === null) {
        echo "Error: Failed to parse results for method '$method'\n";
        echo "Raw output: $output\n";
        continue;
    }
    
    // Store results for comparison
    $allResults[$method] = $results;
    
    echo "Method: {$results['method']}\n";
    echo "Loop Time: " . formatTime($results['loop_time']) . "\n";
    echo "Peak Memory: " . formatBytes($results['peak_memory']) . "\n";
    echo "Starting Peak Memory: " . formatBytes($results['starting_peak_memory']) . "\n";
    echo "Conversion Peak Memory: " . formatBytes($results['conversion_peak_memory']) . "\n";
    echo "Memory Used: " . formatBytes($results['memory_used']) . "\n";
    echo "\n";
}

// Display comparisons if we have results for multiple methods
if (count($allResults) >= 2) {
    echo "\n=== PERFORMANCE COMPARISON ===\n\n";
    
    $methodNames = array_keys($allResults);
    
    // Display all pairwise comparisons
    for ($i = 0; $i < count($methodNames); $i++) {
        for ($j = $i + 1; $j < count($methodNames); $j++) {
            $method1 = $methodNames[$i];
            $method2 = $methodNames[$j];
            
            echo sprintf("=== %s vs %s ===\n", $method1, $method2);
            
            $results1 = $allResults[$method1];
            $results2 = $allResults[$method2];
            
            // Calculate percentage differences
            $timeDiff = calculatePercentageDifference($results1['loop_time'], $results2['loop_time']);
            $memoryDiff = calculatePercentageDifference($results1['memory_used'], $results2['memory_used']);
            $conversionPeakDiff = calculatePercentageDifference($results1['conversion_peak_memory'], $results2['conversion_peak_memory']);
            
            // Display comparison
            if ($timeDiff > 0) {
                echo sprintf("  • %s is %.1f%% SLOWER than %s", $method1, abs($timeDiff), $method2);
            } elseif ($timeDiff < 0) {
                echo sprintf("  • %s is %.1f%% FASTER than %s", $method1, abs($timeDiff), $method2);
            } else {
                echo sprintf("  • %s has similar execution time to %s", $method1, $method2);
            }
            
            if ($memoryDiff > 0) {
                echo sprintf(" but uses %.1f%% MORE memory", abs($memoryDiff));
            } elseif ($memoryDiff < 0) {
                echo sprintf(" and uses %.1f%% LESS memory", abs($memoryDiff));
            } else {
                echo " with similar memory usage";
            }
            
            if ($conversionPeakDiff > 0) {
                echo sprintf(" and %.1f%% MORE conversion peak memory\n", abs($conversionPeakDiff));
            } elseif ($conversionPeakDiff < 0) {
                echo sprintf(" and %.1f%% LESS conversion peak memory\n", abs($conversionPeakDiff));
            } else {
                echo " with similar conversion peak memory\n";
            }
            
            // Raw differences
            echo sprintf("    Raw differences:\n");
            echo sprintf("      • Time: %.3f ms vs %.3f ms (difference: %.3f ms)\n", 
                         $results1['loop_time'], $results2['loop_time'], 
                         $results1['loop_time'] - $results2['loop_time']);
            echo sprintf("      • Memory Used: %s vs %s (difference: %s)\n", 
                         formatBytes($results1['memory_used']), formatBytes($results2['memory_used']),
                         formatBytes(abs($results1['memory_used'] - $results2['memory_used'])));
            echo sprintf("      • Peak Memory: %s vs %s (difference: %s)\n", 
                         formatBytes($results1['peak_memory']), formatBytes($results2['peak_memory']),
                         formatBytes(abs($results1['peak_memory'] - $results2['peak_memory'])));
            echo sprintf("      • Conversion Peak Memory: %s vs %s (difference: %s)\n", 
                         formatBytes($results1['conversion_peak_memory']), formatBytes($results2['conversion_peak_memory']),
                         formatBytes(abs($results1['conversion_peak_memory'] - $results2['conversion_peak_memory'])));
            echo "\n";
        }
    }
}