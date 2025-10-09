#include <stdlib.h>
#include <string.h>

// IntArray struct to match the Rust FFI interface
typedef struct {
    int *data;
    size_t len;
    size_t capacity;
} IntArray;

// Forward declarations
static IntArray* int_array_new(size_t initial_capacity);
static int int_array_grow(IntArray *arr);
static int int_array_push(IntArray *arr, int value);
void int_array_free(IntArray* arr);

// Internal function to create a new IntArray with initial capacity
static IntArray* int_array_new(size_t initial_capacity) {
    IntArray *arr = malloc(sizeof(IntArray));
    if (!arr) {
        return NULL;
    }
    
    if (initial_capacity > 0) {
        arr->data = malloc(initial_capacity * sizeof(int));
        if (!arr->data) {
            free(arr);
            return NULL;
        }
    } else {
        arr->data = NULL;
    }
    
    arr->len = 0;
    arr->capacity = initial_capacity;
    return arr;
}

// Internal function to grow the array capacity
static int int_array_grow(IntArray *arr) {
    size_t new_capacity = arr->capacity == 0 ? 16 : arr->capacity * 2;
    int *new_data = realloc(arr->data, new_capacity * sizeof(int));
    if (!new_data) {
        return -1; // Failed to grow
    }
    
    arr->data = new_data;
    arr->capacity = new_capacity;
    return 0;
}

// Internal function to add an integer to the array
static int int_array_push(IntArray *arr, int value) {
    if (arr->len >= arr->capacity) {
        if (int_array_grow(arr) != 0) {
            return -1; // Failed to grow
        }
    }
    
    arr->data[arr->len] = value;
    arr->len++;
    return 0;
}

// Main parsing function using optimized single-pass algorithm
IntArray* explode_int(const char* input, const char* delimiter) {
    if (!input) {
        return NULL;
    }
    
    // Default delimiter if not provided
    const char* delim = delimiter ? delimiter : ",";
    size_t delim_len = strlen(delim);
    size_t input_len = strlen(input);
    
    if (input_len == 0) {
        return int_array_new(0);
    }
    
    // Estimate initial capacity based on string length
    size_t estimated_count = input_len / 6; // Rough estimate: average 6 chars per number
    if (estimated_count < 16) estimated_count = 16;
    
    IntArray *result = int_array_new(estimated_count);
    if (!result) {
        return NULL;
    }
    
    // Single-pass parsing without string copying (optimized algorithm from PHP extension)
    const char *start = input;
    const char *end = input + input_len;
    const char *current = start;
    const char *token_start = start;
    
    while (current <= end) {
        // Check if we found delimiter or reached end
        int found_delimiter = 0;
        if (current < end && delim_len == 1) {
            // Optimize for single-character delimiter (most common case)
            found_delimiter = (*current == *delim);
        } else if (current < end && delim_len > 1) {
            // Multi-character delimiter
            if (current + delim_len <= end) {
                found_delimiter = (memcmp(current, delim, delim_len) == 0);
            }
        }
        
        if (found_delimiter || current == end) {
            // Process the token from token_start to current
            size_t token_len = current - token_start;
            
            if (token_len > 0) {
                // Skip leading whitespace
                const char *token_ptr = token_start;
                while (token_ptr < current && (*token_ptr == ' ' || *token_ptr == '\t' || 
                       *token_ptr == '\n' || *token_ptr == '\r')) {
                    token_ptr++;
                    token_len--;
                }
                
                // Skip trailing whitespace
                const char *token_end = current;
                while (token_end > token_ptr && (*(token_end-1) == ' ' || *(token_end-1) == '\t' || 
                       *(token_end-1) == '\n' || *(token_end-1) == '\r')) {
                    token_end--;
                    token_len--;
                }
                
                if (token_len > 0) {
                    // Manual integer parsing to avoid string copying
                    // Handle negative numbers
                    int int_val = 0;
                    int sign = 1;
                    const char *parse_ptr = token_ptr;
                    
                    if (parse_ptr < token_end && *parse_ptr == '-') {
                        sign = -1;
                        parse_ptr++;
                    } else if (parse_ptr < token_end && *parse_ptr == '+') {
                        parse_ptr++;
                    }
                    
                    // Parse digits
                    int found_digits = 0;
                    while (parse_ptr < token_end && *parse_ptr >= '0' && *parse_ptr <= '9') {
                        int_val = int_val * 10 + (*parse_ptr - '0');
                        parse_ptr++;
                        found_digits = 1;
                    }
                    
                    if (found_digits) {
                        if (int_array_push(result, int_val * sign) != 0) {
                            // Failed to add element, cleanup and return NULL
                            int_array_free(result);
                            return NULL;
                        }
                    }
                }
            }
            
            // Move past the delimiter
            if (current < end) {
                current += delim_len;
                token_start = current;
            } else {
                break;
            }
        } else {
            current++;
        }
    }
    
    return result;
}

// Get the length of the array
size_t int_array_len(const IntArray* arr) {
    if (!arr) {
        return 0;
    }
    return arr->len;
}

// Get a pointer to the data array
const int* int_array_data(const IntArray* arr) {
    if (!arr) {
        return NULL;
    }
    return arr->data;
}

// Get an element at a specific index
int int_array_get(const IntArray* arr, size_t index) {
    if (!arr || index >= arr->len) {
        return 0;
    }
    return arr->data[index];
}

// Free the IntArray
void int_array_free(IntArray* arr) {
    if (!arr) {
        return;
    }
    
    if (arr->data) {
        free(arr->data);
    }
    free(arr);
}
