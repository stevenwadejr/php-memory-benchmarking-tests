use std::ffi::{CStr, CString};
use std::os::raw::{c_char, c_int};
use std::ptr;
use std::slice;

#[repr(C)]
pub struct IntArray {
    data: *mut c_int,
    len: usize,
    capacity: usize,
}

impl IntArray {
    fn new() -> Self {
        IntArray {
            data: ptr::null_mut(),
            len: 0,
            capacity: 0,
        }
    }

    fn with_capacity(capacity: usize) -> Self {
        let layout = std::alloc::Layout::from_size_align(
            capacity * std::mem::size_of::<c_int>(),
            std::mem::align_of::<c_int>(),
        ).unwrap();
        
        let data = unsafe { std::alloc::alloc(layout) as *mut c_int };
        
        IntArray {
            data,
            len: 0,
            capacity,
        }
    }

    fn push(&mut self, value: c_int) {
        if self.len >= self.capacity {
            self.grow();
        }
        unsafe {
            *self.data.add(self.len) = value;
        }
        self.len += 1;
    }

    fn grow(&mut self) {
        let new_capacity = if self.capacity == 0 { 4 } else { self.capacity * 2 };
        
        let new_layout = std::alloc::Layout::from_size_align(
            new_capacity * std::mem::size_of::<c_int>(),
            std::mem::align_of::<c_int>(),
        ).unwrap();

        let new_data = if self.capacity == 0 {
            unsafe { std::alloc::alloc(new_layout) as *mut c_int }
        } else {
            let old_layout = std::alloc::Layout::from_size_align(
                self.capacity * std::mem::size_of::<c_int>(),
                std::mem::align_of::<c_int>(),
            ).unwrap();
            
            unsafe {
                std::alloc::realloc(
                    self.data as *mut u8,
                    old_layout,
                    new_capacity * std::mem::size_of::<c_int>(),
                ) as *mut c_int
            }
        };

        self.data = new_data;
        self.capacity = new_capacity;
    }
}

/// Parse a comma-separated string of integers into an array
/// Returns a pointer to an IntArray struct
#[no_mangle]
pub extern "C" fn explode_int(input: *const c_char, delimiter: *const c_char) -> *mut IntArray {
    if input.is_null() {
        return ptr::null_mut();
    }

    let c_str = unsafe { CStr::from_ptr(input) };
    let input_str = match c_str.to_str() {
        Ok(s) => s,
        Err(_) => return ptr::null_mut(),
    };

    let delim_str = if delimiter.is_null() {
        ","
    } else {
        let delim_c_str = unsafe { CStr::from_ptr(delimiter) };
        match delim_c_str.to_str() {
            Ok(s) => s,
            Err(_) => ",",
        }
    };

    // Estimate capacity based on string length and delimiter
    let estimated_count = input_str.matches(delim_str).count() + 1;
    let mut result = IntArray::with_capacity(estimated_count);

    for part in input_str.split(delim_str) {
        let trimmed = part.trim();
        if !trimmed.is_empty() {
            if let Ok(num) = trimmed.parse::<i32>() {
                result.push(num);
            }
        }
    }

    Box::into_raw(Box::new(result))
}

/// Get the length of the array
#[no_mangle]
pub extern "C" fn int_array_len(arr: *const IntArray) -> usize {
    if arr.is_null() {
        return 0;
    }
    unsafe { (*arr).len }
}

/// Get a pointer to the data array
#[no_mangle]
pub extern "C" fn int_array_data(arr: *const IntArray) -> *const c_int {
    if arr.is_null() {
        return ptr::null();
    }
    unsafe { (*arr).data }
}

/// Get an element at a specific index
#[no_mangle]
pub extern "C" fn int_array_get(arr: *const IntArray, index: usize) -> c_int {
    if arr.is_null() {
        return 0;
    }
    unsafe {
        let array = &*arr;
        if index < array.len {
            *array.data.add(index)
        } else {
            0
        }
    }
}

/// Free the IntArray
#[no_mangle]
pub extern "C" fn int_array_free(arr: *mut IntArray) {
    if arr.is_null() {
        return;
    }

    unsafe {
        let array = Box::from_raw(arr);
        if !array.data.is_null() {
            let layout = std::alloc::Layout::from_size_align(
                array.capacity * std::mem::size_of::<c_int>(),
                std::mem::align_of::<c_int>(),
            ).unwrap();
            std::alloc::dealloc(array.data as *mut u8, layout);
        }
    }
}