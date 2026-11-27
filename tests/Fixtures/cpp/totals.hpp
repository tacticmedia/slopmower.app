#ifndef BILLING_TOTALS_H
#define BILLING_TOTALS_H

#define BILLING_SCALE 2

namespace billing {

/// Sums the lines of an invoice.
template <typename T>
class Totals : public Base {
public:
    Totals();
    ~Totals();
    T total() const;
    int count() const { return static_cast<int>(lines.size()); }
    bool operator==(const Totals &other) const;

private:
    std::vector<T> lines;
    static const int SCALE = 2;
};

enum class Currency { Eur, Usd };

using Id = long;

struct Line {
    long cents;
};

int *make(int n);

}  // namespace billing

template <typename T>
T billing::Totals<T>::total() const
{
    auto add = [](T a, T b) { return a + b; };
    return T();
}

extern "C" int legacy_total(void);

#endif
