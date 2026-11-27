import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { SYMBOL_KINDS } from '../../assets/api/types/common.ts';
import { extract, isKind, type SymbolTable } from './extract.ts';
import { BROWSER_LANGUAGES, type LoadedLanguage, loadLanguage, loadLanguages } from './languages.ts';
import { NODE_FILES } from './nodeFiles.ts';

type Row = [kind: string, fqn: string, name: string, parentFqn: string | null, start: number, end: number, declarationStartLine: number, docStartLine: number | null];

const languages = await loadLanguages(NODE_FILES);

function language(id: string): LoadedLanguage {
    const loaded = languages.get(id);
    if (undefined === loaded) {
        throw new Error(`No language ${id}.`);
    }

    return loaded;
}

function rows({ symbols }: SymbolTable): Row[] {
    return symbols.map((symbol) => [symbol.kind, symbol.fqn, symbol.name, symbol.parentFqn, symbol.startLine, symbol.endLine, symbol.declarationStartLine, symbol.docStartLine]);
}

function fixture(id: string, file: string): Row[] {
    const table = extract(language(id), readFileSync(new URL(`../../tests/Fixtures/${id}/${file}`, import.meta.url), 'utf8'));
    expect(table.parseError).toBe(false);

    return rows(table);
}

describe('ExtractTest', () => {
    it('The JavaScript fixture gives its table', () => {
        expect(fixture('javascript', 'Invoice.js')).toEqual([
            ['class', 'InvoiceTotals', 'InvoiceTotals', null, 3, 29, 6, 3],
            ['property', 'InvoiceTotals.taxRate', 'taxRate', 'InvoiceTotals', 7, 8, 8, 7],
            ['property', 'InvoiceTotals.#lines', '#lines', 'InvoiceTotals', 10, 10, 10, null],
            ['method', 'InvoiceTotals.fromLines()', 'fromLines', 'InvoiceTotals', 12, 17, 12, null],
            ['method', 'InvoiceTotals.total()', 'total', 'InvoiceTotals', 19, 28, 22, 19],
            ['constant', 'CURRENCY', 'CURRENCY', null, 31, 31, 31, null],
            ['function', 'formatTotal()', 'formatTotal', null, 33, 33, 33, null],
            ['function', 'lineNumbers()', 'lineNumbers', null, 35, 37, 35, null],
        ]);
    });

    it('The JSX fixture gives its table', () => {
        expect(fixture('jsx', 'InvoiceView.jsx')).toEqual([
            ['function', 'InvoiceLine()', 'InvoiceLine', null, 3, 10, 6, 3],
            ['function', 'InvoiceList()', 'InvoiceList', null, 12, 18, 12, null],
            ['class', 'InvoiceView', 'InvoiceView', null, 20, 24, 20, null],
            ['method', 'InvoiceView.render()', 'render', 'InvoiceView', 21, 23, 21, null],
        ]);
    });

    it('The TypeScript fixture with satisfies, decorators, using, and const type parameters gives its table', () => {
        expect(fixture('typescript', 'Invoice.ts')).toEqual([
            ['interface', 'Line', 'Line', null, 3, 7, 3, null],
            ['property', 'Line.amount', 'amount', 'Line', 4, 5, 5, 4],
            ['method', 'Line.label()', 'label', 'Line', 6, 6, 6, null],
            ['type', 'Currency', 'Currency', null, 9, 9, 9, null],
            ['enum', 'Status', 'Status', null, 11, 14, 11, null],
            ['enum_case', 'Status.Draft', 'Draft', 'Status', 12, 12, 12, null],
            ['enum_case', 'Status.Paid', 'Paid', 'Status', 13, 13, 13, null],
            ['class', 'InvoiceTotals', 'InvoiceTotals', null, 16, 40, 19, 16],
            ['property', 'InvoiceTotals.lines', 'lines', 'InvoiceTotals', 21, 21, 21, null],
            ['method', 'InvoiceTotals.constructor()', 'constructor', 'InvoiceTotals', 23, 25, 23, null],
            ['method', 'InvoiceTotals.total()', 'total', 'InvoiceTotals', 27, 35, 27, null],
            ['method', 'InvoiceTotals.clear()', 'clear', 'InvoiceTotals', 37, 39, 38, 37],
            ['module', 'Defaults', 'Defaults', null, 42, 48, 42, null],
            ['constant', 'Defaults.CURRENCY', 'CURRENCY', 'Defaults', 43, 43, 43, null],
            ['function', 'Defaults.rate()', 'rate', 'Defaults', 45, 47, 45, null],
            ['function', 'openScope()', 'openScope', null, 50, 50, 50, null],
        ]);
    });

    it('The TSX fixture gives its table', () => {
        expect(fixture('tsx', 'InvoiceView.tsx')).toEqual([
            ['type', 'Props', 'Props', null, 3, 3, 3, null],
            ['function', 'InvoiceView()', 'InvoiceView', null, 5, 15, 8, 5],
            ['function', 'Empty()', 'Empty', null, 17, 17, 17, null],
        ]);
    });

    it('The Python fixture with decorators, a nested class, and a function in a method gives its table', () => {
        expect(fixture('python', 'invoice.py')).toEqual([
            ['class', 'Line', 'Line', null, 7, 18, 7, null],
            ['class', 'Line.Meta', 'Meta', 'Line', 14, 18, 14, null],
            ['method', 'Line.Meta.describe()', 'describe', 'Line.Meta', 17, 18, 17, null],
            ['class', 'InvoiceTotals', 'InvoiceTotals', null, 21, 38, 21, null],
            ['method', 'InvoiceTotals.__init__()', '__init__', 'InvoiceTotals', 22, 23, 22, null],
            ['method', 'InvoiceTotals.total()', 'total', 'InvoiceTotals', 25, 34, 25, null],
            ['method', 'InvoiceTotals.load()', 'load', 'InvoiceTotals', 36, 38, 36, null],
            ['function', 'format_total()', 'format_total', null, 41, 42, 41, null],
        ]);
    });

    it('The Go fixture with a receiver type of another file, pointer and generic receivers, and doc comment blocks gives its table', () => {
        expect(fixture('go', 'totals.go')).toEqual([
            ['type', 'Currency', 'Currency', null, 9, 10, 10, 9],
            ['constant', 'Scale', 'Scale', null, 13, 14, 14, 13],
            ['constant', 'Rounding', 'Rounding', null, 15, 15, 15, null],
            ['struct', 'Totals', 'Totals', null, 18, 24, 20, 18],
            ['property', 'Totals.Lines', 'Lines', 'Totals', 21, 22, 22, 21],
            ['property', 'Totals.Currency', 'Currency', 'Totals', 23, 23, 23, null],
            ['interface', 'Amount', 'Amount', null, 26, 29, 27, 26],
            ['method', 'Amount.Cents()', 'Cents', 'Amount', 28, 28, 28, null],
            ['method', 'Totals.Sum()', 'Sum', 'Totals', 31, 41, 32, 31],
            ['method', 'Totals.Count()', 'Count', 'Totals', 43, 43, 43, null],
            ['method', 'Line.Cents()', 'Cents', 'Line', 47, 47, 47, null],
            ['function', 'Format()', 'Format', null, 49, 52, 49, null],
        ]);
    });

    it('The Rust fixture with impls, two From impls, nested modules, a macro, and attributes after a doc comment gives its table', () => {
        expect(fixture('rust', 'totals.rs')).toEqual([
            ['constant', 'SCALE', 'SCALE', null, 5, 6, 6, 5],
            ['struct', 'Total', 'Total', null, 8, 15, 9, 8],
            ['property', 'Total::cents', 'cents', 'Total', 12, 13, 13, 12],
            ['property', 'Total::currency', 'currency', 'Total', 14, 14, 14, null],
            ['enum', 'Currency', 'Currency', null, 17, 21, 17, null],
            ['enum_case', 'Currency::Aud', 'Aud', 'Currency', 19, 19, 19, null],
            ['enum_case', 'Currency::Eur', 'Eur', 'Currency', 20, 20, 20, null],
            ['constant', 'Total::ZERO', 'ZERO', 'Total', 24, 24, 24, null],
            ['method', 'Total::new()', 'new', 'Total', 26, 31, 26, null],
            ['method', '<Total as From<i64>>::from()', 'from', 'Total', 35, 37, 35, null],
            ['method', '<Total as From<u32>>::from()', 'from', 'Total', 41, 43, 41, null],
            ['type', '<Total as std::ops::Add<i64>>::Output', 'Output', 'Total', 47, 47, 47, null],
            ['method', '<Total as std::ops::Add<i64>>::add()', 'add', 'Total', 49, 51, 49, null],
            ['method', '<Total as fmt::Display>::fmt()', 'fmt', 'Total', 55, 57, 55, null],
            ['trait', 'Rounding', 'Rounding', null, 60, 62, 60, null],
            ['method', 'Rounding::round()', 'round', 'Rounding', 61, 61, 61, null],
            ['macro', 'total!', 'total', null, 64, 68, 64, null],
            ['module', 'billing', 'billing', null, 70, 80, 70, null],
            ['module', 'billing::tax', 'tax', 'billing', 71, 79, 71, null],
            ['struct', 'billing::tax::Rate', 'Rate', 'billing::tax', 72, 72, 72, null],
            ['method', 'billing::tax::Rate::value()', 'value', 'billing::tax::Rate', 75, 77, 75, null],
        ]);
    });

    it('The Java fixture with a record, an annotation on a method, nested types, an enum with constants, and constructors gives its table', () => {
        expect(fixture('java', 'InvoiceTotals.java')).toEqual([
            ['class', 'InvoiceTotals', 'InvoiceTotals', null, 5, 63, 8, 5],
            ['property', 'InvoiceTotals.SCALE', 'SCALE', 'InvoiceTotals', 9, 10, 10, 9],
            ['property', 'InvoiceTotals.lines', 'lines', 'InvoiceTotals', 12, 12, 12, null],
            ['method', 'InvoiceTotals.InvoiceTotals()', 'InvoiceTotals', 'InvoiceTotals', 14, 16, 14, null],
            ['method', 'InvoiceTotals.total()', 'total', 'InvoiceTotals', 18, 25, 19, 18],
            ['method', 'InvoiceTotals.toString()', 'toString', 'InvoiceTotals', 27, 33, 27, null],
            ['class', 'InvoiceTotals.Line', 'Line', 'InvoiceTotals', 35, 38, 35, null],
            ['method', 'InvoiceTotals.Line.Line()', 'Line', 'InvoiceTotals.Line', 36, 37, 36, null],
            ['enum', 'InvoiceTotals.Currency', 'Currency', 'InvoiceTotals', 40, 59, 40, null],
            ['enum_case', 'InvoiceTotals.Currency.AUD', 'AUD', 'InvoiceTotals.Currency', 41, 42, 42, 41],
            ['enum_case', 'InvoiceTotals.Currency.EUR', 'EUR', 'InvoiceTotals.Currency', 43, 48, 43, null],
            ['property', 'InvoiceTotals.Currency.sign', 'sign', 'InvoiceTotals.Currency', 50, 50, 50, null],
            ['method', 'InvoiceTotals.Currency.Currency()', 'Currency', 'InvoiceTotals.Currency', 52, 54, 52, null],
            ['method', 'InvoiceTotals.Currency.sign()', 'sign', 'InvoiceTotals.Currency', 56, 58, 56, null],
            ['class', 'InvoiceTotals.Rounding', 'Rounding', 'InvoiceTotals', 61, 62, 61, null],
            ['interface', 'Audited', 'Audited', null, 65, 67, 65, null],
            ['method', 'Audited.value()', 'value', 'Audited', 66, 66, 66, null],
        ]);
    });

    it('The C# fixtures with a file-scoped namespace, a block namespace, a property, an attribute, and a /// block give their tables', () => {
        expect(fixture('csharp', 'InvoiceTotals.cs')).toEqual([
            ['class', 'InvoiceTotals', 'InvoiceTotals', null, 6, 35, 9, 6],
            ['property', 'InvoiceTotals.Scale', 'Scale', 'InvoiceTotals', 12, 13, 13, 12],
            ['property', 'InvoiceTotals.lines', 'lines', 'InvoiceTotals', 15, 15, 15, null],
            ['property', 'InvoiceTotals.Changed', 'Changed', 'InvoiceTotals', 17, 17, 17, null],
            ['method', 'InvoiceTotals.InvoiceTotals()', 'InvoiceTotals', 'InvoiceTotals', 19, 22, 19, null],
            ['property', 'InvoiceTotals.Count', 'Count', 'InvoiceTotals', 24, 25, 25, 24],
            ['method', 'InvoiceTotals.Total()', 'Total', 'InvoiceTotals', 27, 32, 27, null],
            ['class', 'InvoiceTotals.Line', 'Line', 'InvoiceTotals', 34, 34, 34, null],
            ['enum', 'Currency', 'Currency', null, 37, 41, 37, null],
            ['enum_case', 'Currency.Aud', 'Aud', 'Currency', 39, 39, 39, null],
            ['enum_case', 'Currency.Eur', 'Eur', 'Currency', 40, 40, 40, null],
            ['struct', 'Money', 'Money', null, 43, 43, 43, null],
            ['interface', 'IRounding', 'IRounding', null, 45, 48, 45, null],
            ['method', 'IRounding.Round()', 'Round', 'IRounding', 47, 47, 47, null],
            ['type', 'TotalChanged', 'TotalChanged', null, 50, 50, 50, null],
        ]);
        expect(fixture('csharp', 'Tax.cs')).toEqual([
            ['struct', 'Rate', 'Rate', null, 5, 9, 6, 5],
            ['property', 'Rate.Value', 'Value', 'Rate', 8, 8, 8, null],
            ['class', 'Defaults', 'Defaults', null, 12, 15, 12, null],
            ['property', 'Defaults.Gst', 'Gst', 'Defaults', 14, 14, 14, null],
        ]);
    });

    it('The Ruby fixture with nested modules and classes, def self.m, private def, a constant, and doc comments before the first statement of a body gives its table', () => {
        expect(fixture('ruby', 'invoice_totals.rb')).toEqual([
            ['module', 'Billing', 'Billing', null, 3, 43, 4, 3],
            ['constant', 'Billing::SCALE', 'SCALE', 'Billing', 5, 6, 6, 5],
            ['module', 'Billing::Tax', 'Tax', 'Billing', 8, 15, 8, null],
            ['class', 'Billing::Tax::Rate', 'Rate', 'Billing::Tax', 9, 14, 10, 9],
            ['method', 'Billing::Tax::Rate::initialize()', 'initialize', 'Billing::Tax::Rate', 11, 13, 11, null],
            ['class', 'Billing::InvoiceTotals', 'InvoiceTotals', 'Billing', 17, 39, 18, 17],
            ['method', 'Billing::InvoiceTotals::from()', 'from', 'Billing::InvoiceTotals', 19, 22, 20, 19],
            ['method', 'Billing::InvoiceTotals::total()', 'total', 'Billing::InvoiceTotals', 24, 27, 24, null],
            ['method', 'Billing::InvoiceTotals::round()', 'round', 'Billing::InvoiceTotals', 29, 32, 30, 29],
            ['method', 'Billing::InvoiceTotals::empty()', 'empty', 'Billing::InvoiceTotals', 35, 37, 35, null],
            ['class', 'Billing::Tax::Exempt', 'Exempt', 'Billing::Tax', 41, 42, 41, null],
            ['function', 'format_total()', 'format_total', null, 45, 47, 45, null],
        ]);
    });

    it('The Bash fixture with both function forms and a doc comment after the shebang gives its table', () => {
        expect(fixture('shellscript', 'release.sh')).toEqual([
            ['function', 'version()', 'version', null, 2, 6, 4, 2],
            ['function', 'build()', 'build', null, 8, 11, 8, null],
            ['function', 'publish()', 'publish', null, 13, 15, 13, null],
        ]);
    });

    it('The Scala fixture with a companion object, a case class, a trait, enum cases, and a top-level def gives its table', () => {
        expect(fixture('scala', 'InvoiceTotals.scala')).toEqual([
            ['trait', 'Amount', 'Amount', null, 3, 7, 4, 3],
            ['method', 'Amount.cents()', 'cents', 'Amount', 5, 5, 5, null],
            ['property', 'Amount.currency', 'currency', 'Amount', 6, 6, 6, null],
            ['class', 'InvoiceTotals', 'InvoiceTotals', null, 9, 25, 10, 9],
            ['property', 'InvoiceTotals.scale', 'scale', 'InvoiceTotals', 12, 12, 12, null],
            ['method', 'InvoiceTotals.total()', 'total', 'InvoiceTotals', 14, 18, 15, 14],
            ['type', 'InvoiceTotals.Lines', 'Lines', 'InvoiceTotals', 22, 22, 22, null],
            ['method', 'InvoiceTotals.empty()', 'empty', 'InvoiceTotals', 24, 24, 24, null],
            ['enum', 'Currency', 'Currency', null, 27, 32, 27, null],
            ['enum_case', 'Currency.Aud', 'Aud', 'Currency', 28, 28, 28, null],
            ['enum_case', 'Currency.Eur', 'Eur', 'Currency', 28, 28, 28, null],
            ['enum_case', 'Currency.Usd', 'Usd', 'Currency', 30, 31, 31, 30],
            ['function', 'formatTotal()', 'formatTotal', null, 34, 34, 34, null],
        ]);
    });

    it('The Zig fixture with a struct with fields and methods, an enum, and /// blocks gives its table', () => {
        expect(fixture('zig', 'totals.zig')).toEqual([
            ['constant', 'std', 'std', null, 1, 1, 1, null],
            ['constant', 'scale', 'scale', null, 3, 4, 4, 3],
            ['struct', 'Totals', 'Totals', null, 6, 22, 8, 6],
            ['property', 'Totals.lines', 'lines', 'Totals', 9, 10, 10, 9],
            ['property', 'Totals.currency', 'currency', 'Totals', 11, 11, 11, null],
            ['constant', 'Totals.zero', 'zero', 'Totals', 13, 13, 13, null],
            ['method', 'Totals.sum()', 'sum', 'Totals', 15, 21, 16, 15],
            ['enum', 'Currency', 'Currency', null, 24, 31, 24, null],
            ['enum_case', 'Currency.aud', 'aud', 'Currency', 25, 25, 25, null],
            ['enum_case', 'Currency.eur', 'eur', 'Currency', 26, 26, 26, null],
            ['method', 'Currency.code()', 'code', 'Currency', 28, 30, 28, null],
            ['function', 'format()', 'format', null, 33, 35, 33, null],
        ]);
    });

    it('The Lua fixture with M.f, M:m, a local function, and a separator line gives its table', () => {
        expect(fixture('lua', 'totals.lua')).toEqual([
            ['function', 'M.total()', 'total', 'M', 3, 11, 6, 3],
            ['method', 'M.count()', 'count', 'M', 13, 15, 13, null],
            ['function', 'round()', 'round', null, 18, 20, 18, null],
            ['function', 'format_total()', 'format_total', null, 22, 24, 22, null],
        ]);
    });

    it('The C fixture with macros, a typedef of an anonymous struct, a prototype, and a struct in a function body gives its table', () => {
        expect(fixture('c', 'totals.c')).toEqual([
            ['constant', 'SCALE', 'SCALE', null, 4, 4, 4, null],
            ['function', 'SQUARE()', 'SQUARE', null, 5, 5, 5, null],
            ['struct', 'line', 'line', null, 7, 12, 8, 7],
            ['property', 'line.cents', 'cents', 'line', 9, 9, 9, null],
            ['property', 'line.label', 'label', 'line', 10, 10, 10, null],
            ['property', 'line.round', 'round', 'line', 11, 11, 11, null],
            ['struct', 'totals_t', 'totals_t', null, 14, 17, 14, null],
            ['property', 'totals_t.lines', 'lines', 'totals_t', 15, 15, 15, null],
            ['property', 'totals_t.count', 'count', 'totals_t', 16, 16, 16, null],
            ['struct', 'amount', 'amount', null, 19, 19, 19, null],
            ['property', 'amount.cents', 'cents', 'amount', 19, 19, 19, null],
            ['property', 'amount.units', 'units', 'amount', 19, 19, 19, null],
            ['enum', 'currency', 'currency', null, 21, 21, 21, null],
            ['enum_case', 'currency.EUR', 'EUR', 'currency', 21, 21, 21, null],
            ['enum_case', 'currency.USD', 'USD', 'currency', 21, 21, 21, null],
            ['type', 'cents_t', 'cents_t', null, 23, 23, 23, null],
            ['function', 'sum()', 'sum', null, 27, 36, 28, 27],
            ['function', 'label()', 'label', null, 38, 38, 38, null],
        ]);
    });

    it('The C++ header fixture with an include guard, a class template, an out-of-class definition, and extern "C" gives its table', () => {
        expect(fixture('cpp', 'totals.hpp')).toEqual([
            ['constant', 'BILLING_SCALE', 'BILLING_SCALE', null, 4, 4, 4, null],
            ['module', 'billing', 'billing', null, 6, 33, 6, null],
            ['class', 'billing::Totals', 'Totals', 'billing', 8, 21, 9, 8],
            ['method', 'billing::Totals::Totals()', 'Totals', 'billing::Totals', 12, 12, 12, null],
            ['method', 'billing::Totals::~Totals()', '~Totals', 'billing::Totals', 13, 13, 13, null],
            ['method', 'billing::Totals::total()', 'total', 'billing::Totals', 14, 14, 14, null],
            ['method', 'billing::Totals::count()', 'count', 'billing::Totals', 15, 15, 15, null],
            ['method', 'billing::Totals::operator==()', 'operator==', 'billing::Totals', 16, 16, 16, null],
            ['property', 'billing::Totals::lines', 'lines', 'billing::Totals', 19, 19, 19, null],
            ['property', 'billing::Totals::SCALE', 'SCALE', 'billing::Totals', 20, 20, 20, null],
            ['enum', 'billing::Currency', 'Currency', 'billing', 23, 23, 23, null],
            ['enum_case', 'billing::Currency::Eur', 'Eur', 'billing::Currency', 23, 23, 23, null],
            ['enum_case', 'billing::Currency::Usd', 'Usd', 'billing::Currency', 23, 23, 23, null],
            ['type', 'billing::Id', 'Id', 'billing', 25, 25, 25, null],
            ['struct', 'billing::Line', 'Line', 'billing', 27, 29, 27, null],
            ['property', 'billing::Line::cents', 'cents', 'billing::Line', 28, 28, 28, null],
            ['function', 'billing::make()', 'make', 'billing', 31, 31, 31, null],
            ['method', 'Totals::total()', 'total', 'Totals', 35, 40, 35, null],
            ['function', 'legacy_total()', 'legacy_total', null, 42, 42, 42, null],
        ]);
    });

    it('The Elixir fixture with function clauses, @doc and @spec, types, a nested module, a def in a quote, a protocol, implementations, and a delegate gives its table', () => {
        expect(fixture('elixir', 'totals.ex')).toEqual([
            ['module', 'Billing.Totals', 'Billing.Totals', null, 1, 29, 1, null],
            ['type', 'Billing.Totals.t', 't', 'Billing.Totals', 4, 4, 4, null],
            ['type', 'Billing.Totals.cents', 'cents', 'Billing.Totals', 5, 5, 5, null],
            ['function', 'Billing.Totals.add()', 'add', 'Billing.Totals', 9, 14, 11, 9],
            ['function', 'Billing.Totals.round()', 'round', 'Billing.Totals', 16, 16, 16, null],
            ['function', 'Billing.Totals.zero()', 'zero', 'Billing.Totals', 18, 18, 18, null],
            ['function', 'Billing.Totals.__using__()', '__using__', 'Billing.Totals', 20, 24, 20, null],
            ['module', 'Billing.Totals.Line', 'Line', 'Billing.Totals', 26, 28, 26, null],
            ['function', 'Billing.Totals.Line.cents()', 'cents', 'Billing.Totals.Line', 27, 27, 27, null],
            ['interface', 'Billing.Amount', 'Billing.Amount', null, 31, 34, 31, null],
            ['function', 'Billing.Amount.cents()', 'cents', 'Billing.Amount', 33, 33, 33, null],
            ['module', 'Inspect', 'Inspect', null, 36, 38, 36, null],
            ['function', 'Inspect.inspect()', 'inspect', 'Inspect', 37, 37, 37, null],
            ['module', 'Billing.Math', 'Billing.Math', null, 40, 46, 40, null],
            ['function', 'Billing.Math.add()', 'add', 'Billing.Math', 41, 41, 41, null],
            ['module', 'Billing.Math.String.Chars', 'String.Chars', 'Billing.Math', 43, 45, 43, null],
            ['function', 'Billing.Math.String.Chars.to_string()', 'to_string', 'Billing.Math.String.Chars', 44, 44, 44, null],
        ]);
    });

    it('Line breaks in the type and trait of an impl become one space', () => {
        const source = 'impl<T>\n    From<\n        Vec<T>,\n    > for &\'static\n    [T]\n{\n    fn from() {}\n}\n';

        expect(rows(extract(language('rust'), source))).toEqual([['method', "<&'static [T] as From< Vec<T>, >>::from()", 'from', "&'static [T]", 7, 7, 7, null]]);
    });

    it('A syntax error gives a parse error and no symbols', () => {
        const broken: Record<string, string> = {
            typescript: 'export class InvoiceTotals {\n    total(): number {\n',
            python: 'class InvoiceTotals:\n    def total(self) -> int:\n        return (\n',
            go: 'package billing\n\nfunc Total() int {\n',
            rust: 'impl Total {\n    fn new() -> Self {\n',
            java: 'class InvoiceTotals {\n    long total() {\n',
            csharp: 'class InvoiceTotals\n{\n    long Total()\n    {\n',
            ruby: 'class InvoiceTotals\n  def total\n',
            shellscript: 'total() {\n    echo 1\n',
            scala: 'class InvoiceTotals {\n  def total(): Long = {\n',
            zig: 'pub fn total() i64 {\n',
            lua: 'function M.total()\n  return 1\n',
            c: 'long total(void) {\n    return 1;\n',
            cpp: 'class Totals {\n    long total() {\n',
            elixir: 'defmodule Billing.Totals do\n  def total do\n',
        };

        for (const [id, source] of Object.entries(broken)) {
            expect(extract(language(id), source)).toEqual({ parseError: true, symbols: [] });
        }
    });

    it('A parse over the time budget gives a parse error, and the next parse starts from the beginning', () => {
        const source = 'export const LINE = 1;\n'.repeat(20_000);

        expect(extract(language('javascript'), source, 0)).toEqual({ parseError: true, symbols: [] });
        expect(rows(extract(language('javascript'), 'export const LINE = 1;\n'))).toEqual([['constant', 'LINE', 'LINE', null, 1, 1, 1, null]]);
    });

    it('A function in a function body is skipped', () => {
        const source = 'function outer() {\n    function inner() {}\n    const callback = () => {};\n}\n';

        expect(rows(extract(language('javascript'), source))).toEqual([['function', 'outer()', 'outer', null, 1, 4, 1, null]]);
    });

    it('A doc comment before export and before decorators starts the range', () => {
        const exported = '/**\n * Rounds.\n */\nexport function round() {}\n';
        const decorated = 'class Invoice {\n    /** Logs. */\n    @logged\n    @traced\n    clear(): void {}\n}\n';

        expect(rows(extract(language('javascript'), exported))).toEqual([['function', 'round()', 'round', null, 1, 4, 4, 1]]);
        expect(rows(extract(language('typescript'), decorated))[1]).toEqual(['method', 'Invoice.clear()', 'clear', 'Invoice', 2, 5, 3, 2]);
    });

    it('An attribute above the doc comment starts the range and the declaration', () => {
        expect(rows(extract(language('rust'), '#[inline]\n/// Doc.\nfn f() {}\n'))).toEqual([['function', 'f()', 'f', null, 1, 3, 1, 2]]);
    });

    it('A comment after code on its line is no doc comment', () => {
        expect(rows(extract(language('go'), 'package p\n\nvar x = 1 // trailing\nfunc F() {}\n'))).toEqual([['function', 'F()', 'F', null, 4, 4, 4, null]]);
        expect(rows(extract(language('rust'), 'const X: i32 = 1; /// trailing\nfn f() {}\n'))[1]).toEqual(['function', 'f()', 'f', null, 2, 2, 2, null]);
    });

    it('A Lua --- line and the -- lines below it are one doc comment, and -- lines alone are none', () => {
        expect(rows(extract(language('lua'), '--- Sums.\n-- More text.\nfunction f(x) end\n\n-- plain\nfunction g() end\n'))).toEqual([
            ['function', 'f()', 'f', null, 1, 3, 3, 1],
            ['function', 'g()', 'g', null, 6, 6, 6, null],
        ]);
    });

    it('A TypeScript constructor parameter with a modifier is a property of the class', () => {
        const source = 'class A {\n    constructor(private x: number, readonly y: string, z: number) {\n        const local = 1;\n    }\n}\n';

        expect(rows(extract(language('typescript'), source))).toEqual([
            ['class', 'A', 'A', null, 1, 5, 1, null],
            ['method', 'A.constructor()', 'constructor', 'A', 2, 4, 2, null],
            ['property', 'A.x', 'x', 'A', 2, 2, 2, null],
            ['property', 'A.y', 'y', 'A', 2, 2, 2, null],
        ]);
    });

    it('A const in a block, a loop, or a switch is no symbol, and one in a namespace is', () => {
        const blocks = 'if (x) { const L = 5; const f = () => 1; }\nfor (const i = 0; ;) {}\nswitch (x) { case 1: const S = 1; }\n{ const B = 1; }\nconst T = 1;\n';

        expect(rows(extract(language('javascript'), blocks))).toEqual([['constant', 'T', 'T', null, 5, 5, 5, null]]);
        expect(rows(extract(language('typescript'), 'if (x) { const L = 5; }\nnamespace N { const X = 1; }\n'))).toEqual([
            ['module', 'N', 'N', null, 2, 2, 2, null],
            ['constant', 'N.X', 'X', 'N', 2, 2, 2, null],
        ]);
    });

    it('A Python def in an if or try of a class body is a method of the class', () => {
        const source = 'class A:\n    if True:\n        def f(self): pass\n    else:\n        def h(self): pass\n    try:\n        def g(self): pass\n    except E:\n        def k(self): pass\n';

        expect(rows(extract(language('python'), source))).toEqual([
            ['class', 'A', 'A', null, 1, 9, 1, null],
            ['method', 'A.f()', 'f', 'A', 3, 3, 3, null],
            ['method', 'A.h()', 'h', 'A', 5, 5, 5, null],
            ['method', 'A.g()', 'g', 'A', 7, 7, 7, null],
            ['method', 'A.k()', 'k', 'A', 9, 9, 9, null],
        ]);
    });

    it('A Rust impl self::S, also with type arguments or a reference, groups with the struct S, and impl crate::S keeps its path', () => {
        const source = [
            'struct S;',
            'impl self::S { fn m() {} }',
            'impl crate::S { fn n() {} }',
            'mod a { struct T; impl self::T { fn p() {} } }',
            'impl<T> self::S<T> { fn g() {} }',
            'impl From<u8> for &self::S<u8> { fn from() {} }',
            '',
        ].join('\n');

        expect(rows(extract(language('rust'), source))).toEqual([
            ['struct', 'S', 'S', null, 1, 1, 1, null],
            ['method', 'S::m()', 'm', 'S', 2, 2, 2, null],
            ['method', 'crate::S::n()', 'n', 'crate::S', 3, 3, 3, null],
            ['module', 'a', 'a', null, 4, 4, 4, null],
            ['struct', 'a::T', 'T', 'a', 4, 4, 4, null],
            ['method', 'a::T::p()', 'p', 'a::T', 4, 4, 4, null],
            ['method', 'S::g()', 'g', 'S', 5, 5, 5, null],
            ['method', '<S as From<u8>>::from()', 'from', 'S', 6, 6, 6, null],
        ]);
    });

    it('Overload signatures and implementations next to each other join into one symbol', () => {
        const source = [
            '/** Parses. */',
            'export function parse(text: string): number;',
            'export function parse(text: null): null;',
            'export function parse(text: string | null): number | null {',
            '    return null === text ? null : Number(text);',
            '}',
            'export function parse(): void {}',
            '',
        ].join('\n');

        expect(rows(extract(language('typescript'), source))).toEqual([
            ['function', 'parse()', 'parse', null, 1, 7, 2, 1],
        ]);
    });

    it('Declarations with one FQN next to each other join into one symbol over all of them', () => {
        const joined: [id: string, source: string, rows: Row[]][] = [
            ['javascript', 'class A {\n    get x() { return 1; }\n    set x(v) {}\n}\n', [['class', 'A', 'A', null, 1, 4, 1, null], ['method', 'A.x()', 'x', 'A', 2, 3, 2, null]]],
            ['python', '@overload\ndef f(x: int) -> int: ...\n@overload\ndef f(x: str) -> str: ...\ndef f(x):\n    return x\n', [['function', 'f()', 'f', null, 1, 6, 1, null]]],
            [
                'python',
                'class A:\n    @property\n    def x(self):\n        return 1\n    @x.setter\n    def x(self, v):\n        pass\n    @x.deleter\n    def x(self):\n        pass\n',
                [['class', 'A', 'A', null, 1, 10, 1, null], ['method', 'A.x()', 'x', 'A', 2, 10, 2, null]],
            ],
            ['go', 'package p\n\nfunc init() {}\n\nfunc init() {}\n', [['function', 'init()', 'init', null, 3, 5, 3, null]]],
            ['java', 'class A {\n    void m() {}\n    void m(int x) {}\n}\n', [['class', 'A', 'A', null, 1, 4, 1, null], ['method', 'A.m()', 'm', 'A', 2, 3, 2, null]]],
        ];

        for (const [id, source, expected] of joined) {
            expect(rows(extract(language(id), source)), id).toEqual(expected);
        }
    });

    it('A comment between the declarations, or a decorator of the later one, does not stop the join', () => {
        const source = 'class A {\n    get x() { return 1; }\n    // Sets x.\n    @Input() set x(v) {}\n}\n';

        expect(rows(extract(language('typescript'), source))).toEqual([
            ['class', 'A', 'A', null, 1, 5, 1, null],
            ['method', 'A.x()', 'x', 'A', 2, 4, 2, null],
        ]);
    });

    it('Declarations with one FQN and other code between them stay apart', () => {
        expect(rows(extract(language('go'), 'package p\n\nfunc init() {}\n\nfunc F() {}\n\nfunc init() {}\n'))).toEqual([
            ['function', 'init()', 'init', null, 3, 3, 3, null],
            ['function', 'F()', 'F', null, 5, 5, 5, null],
            ['function', 'init()', 'init', null, 7, 7, 7, null],
        ]);
    });

    it('The PHP outline of the browser gives classes and their members, without a namespace', async () => {
        const php = await loadLanguage(BROWSER_LANGUAGES.php ?? expect.unreachable(), NODE_FILES);
        const source = [
            '<?php',
            '',
            'namespace App\\Billing;',
            '',
            '/** Totals. */',
            '#[Final]',
            'final class Invoice',
            '{',
            '    public const SCALE = 2;',
            '',
            '    private int $total = 0;',
            '',
            '    public function total(): int',
            '    {',
            '        return $this->total;',
            '    }',
            '}',
            '',
        ].join('\n');

        expect(rows(extract(php, source))).toEqual([
            ['class', 'Invoice', 'Invoice', null, 5, 17, 6, 5],
            ['class_constant', 'Invoice::SCALE', 'SCALE', 'Invoice', 9, 9, 9, null],
            ['property', 'Invoice::total', 'total', 'Invoice', 11, 11, 11, null],
            ['method', 'Invoice::total()', 'total', 'Invoice', 13, 16, 13, null],
        ]);
    });

    it('The outline worker of the SPA bundles the grammar of every browser language', () => {
        const worker = readFileSync(new URL('../../assets/code/outlineWorker.ts', import.meta.url), 'utf8');

        expect(Object.values(BROWSER_LANGUAGES).filter(({ grammar }) => !worker.includes(`'../../symbols/node_modules/${grammar}'`))).toEqual([]);
    });

    it('Every kind that a query captures is a SymbolKind of the contract', () => {
        const kinds = [...languages.values()].flatMap(({ query }) => query.captureNames.filter(isKind));

        expect(kinds.filter((kind) => !(SYMBOL_KINDS as readonly string[]).includes(kind))).toEqual([]);
    });
});
