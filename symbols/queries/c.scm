; C. A capture named after a SymbolKind value marks the declaration, @name its name. When several patterns capture one
; name, the first pattern wins, so an anonymous struct, union, or enum of a typedef takes the typedef name. A function
; prototype is no symbol: it would share the FQN of its definition. A `#define` without a value is a flag, such as an
; include guard, and no symbol.

[
  (struct_specifier
    name: (type_identifier) @name
    body: (field_declaration_list))
  (union_specifier
    name: (type_identifier) @name
    body: (field_declaration_list))
] @struct

(type_definition
  type: [
    (struct_specifier
      !name
      body: (field_declaration_list))
    (union_specifier
      !name
      body: (field_declaration_list))
  ]
  declarator: (type_identifier) @name) @struct

(field_declaration_list
  (field_declaration
    declarator: [
      (field_identifier) @name
      (pointer_declarator
        declarator: (field_identifier) @name)
      (array_declarator
        declarator: (field_identifier) @name)
      (function_declarator
        declarator: (parenthesized_declarator
          (pointer_declarator
            declarator: (field_identifier) @name)))
    ]) @property)

(enum_specifier
  name: (type_identifier) @name
  body: (enumerator_list)) @enum

(type_definition
  type: (enum_specifier
    !name
    body: (enumerator_list))
  declarator: (type_identifier) @name) @enum

(enumerator_list
  (enumerator
    name: (identifier) @name) @enum_case)

(type_definition
  declarator: [
    (type_identifier) @name
    (pointer_declarator
      declarator: (type_identifier) @name)
    (function_declarator
      declarator: (parenthesized_declarator
        (pointer_declarator
          declarator: (type_identifier) @name)))
  ]) @type

(function_definition
  declarator: [
    (function_declarator
      declarator: (identifier) @name)
    (pointer_declarator
      declarator: (function_declarator
        declarator: (identifier) @name))
  ]) @function

(preproc_def
  name: (identifier) @name
  value: (_)) @constant

(preproc_function_def
  name: (identifier) @name) @function
