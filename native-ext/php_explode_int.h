#ifndef PHP_EXPLODE_INT_H
#define PHP_EXPLODE_INT_H

extern zend_module_entry explode_int_module_entry;
#define phpext_explode_int_ptr &explode_int_module_entry

#define PHP_EXPLODE_INT_VERSION "0.1.0"

#ifdef PHP_WIN32
#	define PHP_EXPLODE_INT_API __declspec(dllexport)
#elif defined(__GNUC__) && __GNUC__ >= 4
#	define PHP_EXPLODE_INT_API __attribute__ ((visibility("default")))
#else
#	define PHP_EXPLODE_INT_API
#endif

#ifdef ZTS
#include "TSRM.h"
#endif

PHP_FUNCTION(explode_int);

#endif	/* PHP_EXPLODE_INT_H */