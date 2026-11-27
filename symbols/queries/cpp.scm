; C++, also for `.h` headers. A capture named after a SymbolKind value marks the declaration, @name its name, and
; @parent the class of an out-of-class member definition, the last qualifier before the name without template arguments.
; When several patterns capture one name, the first pattern wins, so a function in a class body is a method. A
; namespace is a module. A `#define` without a value is a flag, such as an include guard, and no symbol.

[
  (namespace_definition
    name: (namespace_identifier) @name)
  (namespace_definition
    name: (nested_namespace_specifier) @name)
] @module

(class_specifier
  name: (type_identifier) @name
  body: (field_declaration_list)) @class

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
  [
    (function_definition
      declarator: [
        (function_declarator
          declarator: [(field_identifier) (identifier) (destructor_name) (operator_name)] @name)
        (pointer_declarator
          declarator: (function_declarator
            declarator: [(field_identifier) (identifier) (operator_name)] @name))
        (reference_declarator
          (function_declarator
            declarator: [(field_identifier) (identifier) (operator_name)] @name))
      ])
    (field_declaration
      declarator: [
        (function_declarator
          declarator: [(field_identifier) (identifier) (destructor_name) (operator_name)] @name)
        (pointer_declarator
          declarator: (function_declarator
            declarator: [(field_identifier) (identifier) (operator_name)] @name))
        (reference_declarator
          (function_declarator
            declarator: [(field_identifier) (identifier) (operator_name)] @name))
      ])
    (declaration
      declarator: (function_declarator
        declarator: [(field_identifier) (identifier) (destructor_name) (operator_name)] @name))
  ] @method)

(field_declaration_list
  (template_declaration
    [
      (function_definition
        declarator: (function_declarator
          declarator: [(field_identifier) (identifier) (operator_name)] @name))
      (field_declaration
        declarator: (function_declarator
          declarator: [(field_identifier) (identifier) (operator_name)] @name))
      (declaration
        declarator: (function_declarator
          declarator: [(field_identifier) (identifier) (operator_name)] @name))
    ] @method))

(field_declaration_list
  (field_declaration
    declarator: [
      (field_identifier) @name
      (pointer_declarator
        declarator: (field_identifier) @name)
      (reference_declarator
        (field_identifier) @name)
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

(alias_declaration
  name: (type_identifier) @name) @type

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
      declarator: [
        (qualified_identifier
          scope: [
            (namespace_identifier) @parent
            (template_type
              name: (type_identifier) @parent)
          ]
          name: [(identifier) (destructor_name) (operator_name)] @name)
        (qualified_identifier
          name: (qualified_identifier
            scope: [
              (namespace_identifier) @parent
              (template_type
                name: (type_identifier) @parent)
            ]
            name: [(identifier) (destructor_name) (operator_name)] @name))
      ])
    (pointer_declarator
      declarator: (function_declarator
        declarator: (qualified_identifier
          scope: [
            (namespace_identifier) @parent
            (template_type
              name: (type_identifier) @parent)
          ]
          name: [(identifier) (operator_name)] @name)))
    (reference_declarator
      (function_declarator
        declarator: (qualified_identifier
          scope: [
            (namespace_identifier) @parent
            (template_type
              name: (type_identifier) @parent)
          ]
          name: [(identifier) (operator_name)] @name)))
  ]) @method

[
  (function_definition
    declarator: [
      (function_declarator
        declarator: (identifier) @name)
      (pointer_declarator
        declarator: (function_declarator
          declarator: (identifier) @name))
      (reference_declarator
        (function_declarator
          declarator: (identifier) @name))
    ])
  (declaration
    declarator: [
      (function_declarator
        declarator: (identifier) @name)
      (pointer_declarator
        declarator: (function_declarator
          declarator: (identifier) @name))
      (reference_declarator
        (function_declarator
          declarator: (identifier) @name))
    ])
] @function

(preproc_def
  name: (identifier) @name
  value: (_)) @constant

(preproc_function_def
  name: (identifier) @name) @function
