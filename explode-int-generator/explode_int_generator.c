#ifdef HAVE_CONFIG_H
#include "config.h"
#endif

#include "php.h"
#include "php_ini.h"
#include "ext/standard/info.h"
#include "php_explode_int_generator.h"
#include "zend_interfaces.h"
#include <stdlib.h>
#include <string.h>

/* {{{ Structure to hold generator state */
typedef struct {
    zval str_zval;          // Reference to original string zval (no copy!)
    const char *str;        // Pointer to string data (from zval)
    size_t str_len;
    char *delimiter;
    size_t delimiter_len;
    const char *current_pos;
    const char *end_pos;
    int is_finished;
    zval current_value;
    long current_key;
} explode_generator_state;

/* {{{ Custom iterator class for explode_int_generator */
zend_class_entry *explode_int_generator_ce;
zend_object_handlers explode_int_generator_handlers;

typedef struct {
    explode_generator_state state;
    zend_object std;
} explode_int_generator_object;

static inline explode_int_generator_object *explode_int_generator_from_obj(zend_object *obj) {
    return (explode_int_generator_object*)((char*)(obj) - XtOffsetOf(explode_int_generator_object, std));
}

/* Forward declarations for iterator functions */
static void explode_int_generator_rewind(zend_object_iterator *iter);
static int explode_int_generator_valid(zend_object_iterator *iter);
static zval *explode_int_generator_current_data(zend_object_iterator *iter);
static void explode_int_generator_current_key(zend_object_iterator *iter, zval *key);
static void explode_int_generator_move_forward(zend_object_iterator *iter);

/* {{{ Iterator methods */
static void explode_int_generator_rewind(zend_object_iterator *iter) {
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ(iter->data));
    obj->state.current_pos = obj->state.str;
    obj->state.is_finished = (obj->state.str_len == 0);
    obj->state.current_key = 0;
    iter->index = 0;
    ZVAL_NULL(&obj->state.current_value);
    // Get first element
    if (!obj->state.is_finished) {
        explode_int_generator_move_forward(iter);
    }
}

static int explode_int_generator_valid(zend_object_iterator *iter) {
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ(iter->data));
    return obj->state.is_finished ? FAILURE : SUCCESS;
}

static zval *explode_int_generator_current_data(zend_object_iterator *iter) {
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ(iter->data));
    if (obj->state.is_finished) {
        return &EG(uninitialized_zval);
    }
    return &obj->state.current_value;
}

static void explode_int_generator_current_key(zend_object_iterator *iter, zval *key) {
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ(iter->data));
    ZVAL_LONG(key, obj->state.current_key);
}

static void explode_int_generator_move_forward(zend_object_iterator *iter) {
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ(iter->data));
    explode_generator_state *state = &obj->state;
    
    // Only increment for the low-level iterator if we're not calling from rewind (first element)
    int should_increment = !Z_ISNULL(state->current_value);
    if (should_increment) {
        iter->index++;
        state->current_key++;
    }
    
    if (state->is_finished) {
        return;
    }
    
    // Only increment index if this is not the first call (from rewind)
    if (iter->index >= 0 && !Z_ISNULL(state->current_value)) {
        iter->index++;
    }
    
    const char *token_start = state->current_pos;
    const char *current = state->current_pos;
    const char *end = state->end_pos;
    
    // Find next token using optimized parsing
    while (current <= end) {
        int found_delimiter = 0;
        if (current < end && state->delimiter_len == 1) {
            found_delimiter = (*current == *state->delimiter);
        } else if (current < end && state->delimiter_len > 1) {
            if (current + state->delimiter_len <= end) {
                found_delimiter = (memcmp(current, state->delimiter, state->delimiter_len) == 0);
            }
        }
        
        if (found_delimiter || current == end) {
            size_t token_len = current - token_start;
            
            if (token_len > 0) {
                // Skip leading whitespace
                const char *token_ptr = token_start;
                while (token_ptr < current && (*token_ptr == ' ' || *token_ptr == '\t' || 
                       *token_ptr == '\n' || *token_ptr == '\r')) {
                    token_ptr++;
                }
                
                // Skip trailing whitespace
                const char *token_end = current;
                while (token_end > token_ptr && (*(token_end-1) == ' ' || *(token_end-1) == '\t' || 
                       *(token_end-1) == '\n' || *(token_end-1) == '\r')) {
                    token_end--;
                }
                
                if (token_end > token_ptr) {
                    // Parse integer
                    long int_val = 0;
                    int sign = 1;
                    const char *parse_ptr = token_ptr;
                    
                    if (parse_ptr < token_end && *parse_ptr == '-') {
                        sign = -1;
                        parse_ptr++;
                    } else if (parse_ptr < token_end && *parse_ptr == '+') {
                        parse_ptr++;
                    }
                    
                    int found_digits = 0;
                    while (parse_ptr < token_end && *parse_ptr >= '0' && *parse_ptr <= '9') {
                        int_val = int_val * 10 + (*parse_ptr - '0');
                        parse_ptr++;
                        found_digits = 1;
                    }
                    
                    if (found_digits) {
                        ZVAL_LONG(&state->current_value, int_val * sign);
                        state->current_pos = (current < end) ? current + state->delimiter_len : end;
                        return;
                    }
                }
            }
            
            // Move to next token position
            if (current < end) {
                current += state->delimiter_len;
                token_start = current;
                state->current_pos = current;
            } else {
                state->is_finished = 1;
                return;
            }
        } else {
            current++;
        }
    }
    
    state->is_finished = 1;
}

static void explode_int_generator_iterator_dtor(zend_object_iterator *iter) {
    zval_ptr_dtor(&iter->data);
    efree(iter);
}

static zend_object_iterator_funcs explode_int_generator_iterator_funcs = {
    explode_int_generator_iterator_dtor,     // dtor
    explode_int_generator_valid,
    explode_int_generator_current_data,
    explode_int_generator_current_key,
    explode_int_generator_move_forward,
    explode_int_generator_rewind,
    NULL,                                    // invalidate_current
    NULL,                                    // get_gc
};

static zend_object_iterator *explode_int_generator_get_iterator(zend_class_entry *ce, zval *object, int by_ref) {
    if (by_ref) {
        zend_error(E_ERROR, "Iterator cannot be used by reference");
        return NULL;
    }
    
    zend_object_iterator *iterator = emalloc(sizeof(zend_object_iterator));
    
    zend_iterator_init(iterator);
    ZVAL_COPY(&iterator->data, object);
    iterator->funcs = &explode_int_generator_iterator_funcs;
    iterator->index = 0;
    
    return iterator;
}

static zend_object *explode_int_generator_create_object(zend_class_entry *ce) {
    explode_int_generator_object *obj = zend_object_alloc(sizeof(explode_int_generator_object), ce);
    
    zend_object_std_init(&obj->std, ce);
    object_properties_init(&obj->std, ce);
    obj->std.handlers = &explode_int_generator_handlers;
    
    return &obj->std;
}

static void explode_int_generator_free_object(zend_object *object) {
    explode_int_generator_object *obj = explode_int_generator_from_obj(object);
    
    // Release the reference to the original string zval (no efree needed!)
    zval_ptr_dtor(&obj->state.str_zval);
    
    if (obj->state.delimiter) {
        efree(obj->state.delimiter);
    }
    
    zval_dtor(&obj->state.current_value);
    zend_object_std_dtor(&obj->std);
}

/* {{{ PHP_FUNCTION(explode_int_generator) */
PHP_FUNCTION(explode_int_generator)
{
    zval *str_zval;
    char *delimiter = ",";
    size_t delimiter_len = 1;
    
    ZEND_PARSE_PARAMETERS_START(1, 2)
        Z_PARAM_ZVAL(str_zval)
        Z_PARAM_OPTIONAL
        Z_PARAM_STRING(delimiter, delimiter_len)
    ZEND_PARSE_PARAMETERS_END();
    
    // Ensure we have a string
    if (Z_TYPE_P(str_zval) != IS_STRING) {
        zend_type_error("Argument 1 must be of type string");
        RETURN_FALSE;
    }
    
    // Create iterator object
    object_init_ex(return_value, explode_int_generator_ce);
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ_P(return_value));
    
    // Initialize state - hold reference to original string (NO COPY!)
    ZVAL_COPY(&obj->state.str_zval, str_zval);
    obj->state.str = Z_STRVAL_P(str_zval);          // Point to original string data
    obj->state.str_len = Z_STRLEN_P(str_zval);      // Get length from original
    obj->state.delimiter = estrndup(delimiter, delimiter_len);
    obj->state.delimiter_len = delimiter_len;
    obj->state.current_pos = obj->state.str;
    obj->state.end_pos = obj->state.str + obj->state.str_len;
    obj->state.is_finished = (obj->state.str_len == 0);
    obj->state.current_key = 0;
    ZVAL_NULL(&obj->state.current_value);
}
/* }}} */

/* {{{ arginfo for explode_int_generator */
ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_explode_int_generator, 0, 1, IS_OBJECT, 0)
    ZEND_ARG_TYPE_INFO(0, string, IS_STRING, 0)
    ZEND_ARG_TYPE_INFO_WITH_DEFAULT_VALUE(0, delimiter, IS_STRING, 0, "\"\"")
ZEND_END_ARG_INFO()
/* }}} */

/* {{{ Iterator interface methods */
PHP_METHOD(ExplodeIntGeneratorIterator, current)
{
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ_P(ZEND_THIS));
    
    if (obj->state.is_finished) {
        RETURN_NULL();
    }
    
    RETURN_ZVAL(&obj->state.current_value, 1, 0);
}

PHP_METHOD(ExplodeIntGeneratorIterator, key)
{
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ_P(ZEND_THIS));
    RETURN_LONG(obj->state.current_key);
}

PHP_METHOD(ExplodeIntGeneratorIterator, next)
{
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ_P(ZEND_THIS));
    
    if (obj->state.is_finished) {
        return;
    }
    
    // Increment key before getting next value
    obj->state.current_key++;
    
    // Create a temporary iterator to use our existing move_forward logic
    zend_object_iterator temp_iter;
    ZVAL_OBJ(&temp_iter.data, Z_OBJ_P(ZEND_THIS));
    temp_iter.index = obj->state.current_key;
    
    explode_int_generator_move_forward(&temp_iter);
}

PHP_METHOD(ExplodeIntGeneratorIterator, rewind)
{
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ_P(ZEND_THIS));
    
    // Reset to beginning
    obj->state.current_pos = obj->state.str;
    obj->state.is_finished = (obj->state.str_len == 0);
    obj->state.current_key = 0;
    ZVAL_NULL(&obj->state.current_value);
    
    // Get first element if not empty
    if (!obj->state.is_finished) {
        zend_object_iterator temp_iter;
        ZVAL_OBJ(&temp_iter.data, Z_OBJ_P(ZEND_THIS));
        temp_iter.index = 0;
        explode_int_generator_move_forward(&temp_iter);
    }
}

PHP_METHOD(ExplodeIntGeneratorIterator, valid)
{
    explode_int_generator_object *obj = explode_int_generator_from_obj(Z_OBJ_P(ZEND_THIS));
    RETURN_BOOL(!obj->state.is_finished);
}

/* {{{ arginfo for Iterator methods */
ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_current, 0, 0, IS_MIXED, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_key, 0, 0, IS_MIXED, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_next, 0, 0, IS_VOID, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_rewind, 0, 0, IS_VOID, 0)
ZEND_END_ARG_INFO()

ZEND_BEGIN_ARG_WITH_RETURN_TYPE_INFO_EX(arginfo_valid, 0, 0, _IS_BOOL, 0)
ZEND_END_ARG_INFO()
/* }}} */

/* {{{ Class method entries */
static const zend_function_entry explode_int_generator_methods[] = {
    PHP_ME(ExplodeIntGeneratorIterator, current, arginfo_current, ZEND_ACC_PUBLIC)
    PHP_ME(ExplodeIntGeneratorIterator, key, arginfo_key, ZEND_ACC_PUBLIC)
    PHP_ME(ExplodeIntGeneratorIterator, next, arginfo_next, ZEND_ACC_PUBLIC)
    PHP_ME(ExplodeIntGeneratorIterator, rewind, arginfo_rewind, ZEND_ACC_PUBLIC)
    PHP_ME(ExplodeIntGeneratorIterator, valid, arginfo_valid, ZEND_ACC_PUBLIC)
    PHP_FE_END
};

/* {{{ PHP_MINIT_FUNCTION */
PHP_MINIT_FUNCTION(explode_int_generator)
{
    zend_class_entry ce;
    INIT_CLASS_ENTRY(ce, "ExplodeIntGeneratorIterator", explode_int_generator_methods);
    explode_int_generator_ce = zend_register_internal_class(&ce);
    explode_int_generator_ce->create_object = explode_int_generator_create_object;
    explode_int_generator_ce->get_iterator = explode_int_generator_get_iterator;
    explode_int_generator_ce->ce_flags |= ZEND_ACC_FINAL;
    
    // Implement Iterator interface (which extends Traversable)
    zend_class_implements(explode_int_generator_ce, 1, zend_ce_iterator);
    
    memcpy(&explode_int_generator_handlers, &std_object_handlers, sizeof(zend_object_handlers));
    explode_int_generator_handlers.free_obj = explode_int_generator_free_object;
    explode_int_generator_handlers.offset = XtOffsetOf(explode_int_generator_object, std);
    
    return SUCCESS;
}
/* }}} */

/* {{{ explode_int_generator_functions[]
 */
const zend_function_entry explode_int_generator_functions[] = {
    PHP_FE(explode_int_generator, arginfo_explode_int_generator)
    PHP_FE_END
};
/* }}} */

/* {{{ explode_int_generator_module_entry
 */
zend_module_entry explode_int_generator_module_entry = {
    STANDARD_MODULE_HEADER,
    "explode_int_generator",
    explode_int_generator_functions,
    PHP_MINIT(explode_int_generator),
    NULL,
    NULL,
    NULL,
    NULL,
    PHP_EXPLODE_INT_GENERATOR_VERSION,
    STANDARD_MODULE_PROPERTIES
};
/* }}} */

#ifdef COMPILE_DL_EXPLODE_INT_GENERATOR
ZEND_GET_MODULE(explode_int_generator)
#endif
