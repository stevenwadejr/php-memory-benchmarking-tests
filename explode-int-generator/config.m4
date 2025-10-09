PHP_ARG_ENABLE([explode_int_generator],
  [whether to enable explode_int_generator support],
  [AS_HELP_STRING([--enable-explode_int_generator],
    [Enable explode_int_generator support])],
  [no])

if test "$PHP_EXPLODE_INT_GENERATOR" != "no"; then
  PHP_NEW_EXTENSION(explode_int_generator, explode_int_generator.c, $ext_shared)
fi

