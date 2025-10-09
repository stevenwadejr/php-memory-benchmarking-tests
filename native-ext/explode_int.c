#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include "ext/standard/info.h"
#include "php_explode_int.h"
#include <stdlib.h>
#include <string.h>

/* {{{ PHP_FUNCTION(explode_int)
 */
PHP_FUNCTION(explode_int)
{
    char *str;
    size_t str_len;
    char *delimiter = ",";
    size_t delimiter_len = 1;
    
    ZEND_PARSE_PARAMETERS_START(1, 2)
        Z_PARAM_STRING(str, str_len)
        Z_PARAM_OPTIONAL
        Z_PARAM_STRING(delimiter, delimiter_len)
    ZEND_PARSE_PARAMETERS_END();
    
    if (str_len == 0) {
        array_init(return_value);
        return;
    }
    
    array_init(return_value);
    
    // Single-pass parsing without string copying
    const char *start = str;
    const char *end = str + str_len;
    const char *current = start;
    const char *token_start = start;
    
    // Initial array allocation (small, will grow as needed)
    zend_hash_real_init_packed(Z_ARRVAL_P(return_value));
    
    while (current <= end) {
        // Check if we found delimiter or reached end
        int found_delimiter = 0;
        if (current < end && delimiter_len == 1) {
            // Optimize for single-character delimiter (most common case)
            found_delimiter = (*current == *delimiter);
        } else if (current < end && delimiter_len > 1) {
            // Multi-character delimiter
            if (current + delimiter_len <= end) {
                found_delimiter = (memcmp(current, delimiter, delimiter_len) == 0);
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
                    long int_val = 0;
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
                        add_next_index_long(return_value, int_val * sign);
                    }
                }
            }
            
            // Move past the delimiter
            if (current < end) {
                current += delimiter_len;
                token_start = current;
            } else {
                break;
            }
        } else {
            current++;
        }
    }
}
/* }}} */

/* {{{ arginfo for explode_int */
ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_explode_int, 0, 1, IS_ARRAY, 0)
    ZEND_ARG_TYPE_INFO(0, string, IS_STRING, 0)
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, delimiter, IS_STRING, 0, "\"\"")
ZEND_END_ARG_INFO()
/* }}} */

/* {{{ explode_int_functions[]
 */
const zend_function_entry explode_int_functions[] = {
    PHP_FE(explode_int, arginfo_explode_int)
    PHP_FE_END
};
/* }}} */

/* {{{ explode_int_module_entry
 */
zend_module_entry explode_int_module_entry = {
    STANDARD_MODULE_HEADER,
    "explode_int",
    explode_int_functions,
    NULL,
    NULL,
    NULL,
    NULL,
    NULL,
    PHP_EXPLODE_INT_VERSION,
    STANDARD_MODULE_PROPERTIES
};
/* }}} */

#ifdef COMPILE_DL_EXPLODE_INT
ZEND_GET_MODULE(explode_int)
#endif