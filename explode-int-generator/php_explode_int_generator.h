#ifndef PHP_EXPLODE_INT_GENERATOR_H
#define PHP_EXPLODE_INT_GENERATOR_H

extern zend_module_entry explode_int_generator_module_entry;
#define phpext_explode_int_generator_ptr &explode_int_generator_module_entry

#define PHP_EXPLODE_INT_GENERATOR_VERSION "0.1.0"

#ifdef PHP_WIN32
#   define PHP_EXPLODE_INT_GENERATOR_API __declspec(dllexport)
#elif defined(__GNUC__) && __GNUC__ >= 4
#   define PHP_EXPLODE_INT_GENERATOR_API __attribute__ ((visibility("default")))
#else
#   define PHP_EXPLODE_INT_GENERATOR_API
#endif

#ifdef ZTS
#include "TSRM.h"
#endif

PHP_FUNCTION(explode_int_generator);

#endif /* PHP_EXPLODE_INT_GENERATOR_H */

