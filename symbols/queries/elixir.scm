; Elixir. A capture named after a SymbolKind value marks the declaration, @name its name. Definitions are calls, so a
; capture that starts with `_` names the keyword for a predicate and is no kind. A definition or a type counts only as
; a direct child of a module, protocol, or implementation body, so a `def` in a `quote` block is no symbol.

(call
  target: (identifier) @_keyword
  (#any-of? @_keyword "defmodule" "defimpl")
  (arguments
    (alias) @name)) @module

(call
  target: (identifier) @_keyword
  (#eq? @_keyword "defprotocol")
  (arguments
    (alias) @name)) @interface

(call
  target: (identifier) @_container
  (#any-of? @_container "defmodule" "defprotocol" "defimpl")
  (do_block
    (call
      target: (identifier) @_keyword
      (#any-of? @_keyword "def" "defp" "defmacro" "defmacrop" "defguard" "defguardp" "defdelegate")
      (arguments
        .
        [
          (identifier) @name
          (call
            target: (identifier) @name)
          (binary_operator
            left: [
              (identifier) @name
              (call
                target: (identifier) @name)
            ]
            operator: "when")
        ])) @function))

(call
  target: (identifier) @_container
  (#any-of? @_container "defmodule" "defprotocol" "defimpl")
  (do_block
    (unary_operator
      operator: "@"
      operand: (call
        target: (identifier) @_keyword
        (#any-of? @_keyword "type" "typep" "opaque")
        (arguments
          (binary_operator
            left: [
              (identifier) @name
              (call
                target: (identifier) @name)
            ]
            operator: "::")))) @type))
