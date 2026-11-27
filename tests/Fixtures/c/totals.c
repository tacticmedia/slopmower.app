/* Invoice totals. */
#include <stdio.h>

#define SCALE 2
#define SQUARE(x) ((x) * (x))

/** A line of an invoice. */
struct line {
    long cents;
    const char *label;
    int (*round)(long);
};

typedef struct {
    struct line lines[8];
    int count;
} totals_t;

union amount { long cents; double units; };

enum currency { EUR, USD };

typedef long cents_t;

static long sum(const totals_t *totals);

// Adds the lines.
long sum(const totals_t *totals)
{
    struct local { int x; };
    long total = 0;
    for (int i = 0; i < totals->count; i++) {
        total += totals->lines[i].cents;
    }
    return total;
}

char *label(int i) { return 0; }
