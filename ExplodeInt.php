<?php

class ExplodeInt
{
    private FFI $ffi;
    private static ?ExplodeInt $instance = null;

    private function __construct()
    {
        // Check if FFI extension is loaded
        if (!extension_loaded('ffi')) {
            throw new Exception('FFI extension is not loaded. Install/enable php-ffi');
        }

        // Load the shared library
        // $libPath = __DIR__ . '/rust/target/release/libexplode_int.so'; // Linux
        $libPath = __DIR__ . '/rust/target/release/libexplode_int.dylib'; // macOS
        // $libPath = __DIR__ . '/rust/target/release/explode_int.dll'; // Windows

        $this->ffi = FFI::cdef('
            typedef struct {
                int *data;
                size_t len;
                size_t capacity;
            } IntArray;

            IntArray* explode_int(const char* input, const char* delimiter);
            size_t int_array_len(const IntArray* arr);
            const int* int_array_data(const IntArray* arr);
            int int_array_get(const IntArray* arr, size_t index);
            void int_array_free(IntArray* arr);
        ', $libPath);
    }

    public static function getInstance(): ExplodeInt
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Parse a comma-separated string into an array of integers
     * 
     * @param string $str The input string
     * @param string $delimiter The delimiter (default: ',')
     * @return array<int> Array of integers
     */
    public function explode(string $str, string $delimiter = ','): array
    {
        if (empty($str)) {
            return [];
        }

        // Call the Rust function
        $intArrayPtr = $this->ffi->explode_int($str, $delimiter);
        
        if (FFI::isNull($intArrayPtr)) {
            return [];
        }

        try {
            // Get the length
            $len = $this->ffi->int_array_len($intArrayPtr);
            
            if ($len === 0) {
                return [];
            }

            // Get the data pointer
            $dataPtr = $this->ffi->int_array_data($intArrayPtr);
            
            // Create PHP array
            $result = [];
            for ($i = 0; $i < $len; $i++) {
                $result[] = $dataPtr[$i];
            }

            return $result;
            
        } finally {
            // Always free the memory
            $this->ffi->int_array_free($intArrayPtr);
        }
    }

    /**
     * Alternative method that gets elements one by one (safer for very large arrays)
     */
    public function explodeSafe(string $str, string $delimiter = ','): array
    {
        if (empty($str)) {
            return [];
        }

        $intArrayPtr = $this->ffi->explode_int($str, $delimiter);
        
        if (FFI::isNull($intArrayPtr)) {
            return [];
        }

        try {
            $len = $this->ffi->int_array_len($intArrayPtr);
            $result = [];
            
            for ($i = 0; $i < $len; $i++) {
                $result[] = $this->ffi->int_array_get($intArrayPtr, $i);
            }

            return $result;
            
        } finally {
            $this->ffi->int_array_free($intArrayPtr);
        }
    }
}