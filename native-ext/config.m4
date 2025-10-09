PHP_ARG_ENABLE(explode_int, whether to enable explode_int support,
[  --enable-explode_int           Enable explode_int support])

if test "$PHP_EXPLODE_INT" != "no"; then
  PHP_NEW_EXTENSION(explode_int, explode_int.c, $ext_shared)
fi