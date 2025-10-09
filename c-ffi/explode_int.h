#ifndef EXPLODE_INT_H
#define EXPLODE_INT_H

#include <stddef.h>

// IntArray struct to hold parsed integers
typedef struct {
    int *data;
    size_t len;
    size_t capacity;
} IntArray;

// Function declarations for FFI
IntArray* explode_int(const char* input, const char* delimiter);
size_t int_array_len(const IntArray* arr);
const int* int_array_data(const IntArray* arr);
int int_array_get(const IntArray* arr, size_t index);
void int_array_free(IntArray* arr);

#endif // EXPLODE_INT_H

