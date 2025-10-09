CC = gcc
CFLAGS = -Wall -Wextra -O3 -fPIC -std=c99
LDFLAGS = -shared

# Detect OS for library naming
UNAME_S := $(shell uname -s)
ifeq ($(UNAME_S),Darwin)
    TARGET = libexplode_int.dylib
    LDFLAGS += -undefined dynamic_lookup
else ifeq ($(UNAME_S),Linux)
    TARGET = libexplode_int.so
    LDFLAGS += -fPIC
else
    TARGET = explode_int.dll
endif

SRCDIR = .
SOURCES = $(SRCDIR)/explode_int.c
OBJECTS = $(SOURCES:.c=.o)

all: $(TARGET)

$(TARGET): $(OBJECTS)
	$(CC) $(LDFLAGS) -o $@ $^

%.o: %.c
	$(CC) $(CFLAGS) -c $< -o $@

clean:
	rm -f $(OBJECTS) $(TARGET)

test: $(TARGET)
	@echo "Library built successfully: $(TARGET)"
	@echo "Testing with nm (if available):"
	@nm -D $(TARGET) 2>/dev/null | grep explode || echo "nm not available or symbols not found"

.PHONY: all clean test

