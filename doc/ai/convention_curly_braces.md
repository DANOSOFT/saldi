---
name: convention_curly_braces
description: "Give PHP statements their own lines and use braces for multiline or nested control flow"
metadata:
  node_type: memory
  type: project
  originSessionId: 2026-07-13-curly-braces
---

Use braces whenever a control statement has a multiline condition or body. Give blocks with multiple statements or nested control flow a braced, indented body. Put each PHP statement on its own line, including assignments, function calls and includes. A chained assignment may initialize several variables to the same value in one statement. A short control statement with a single simple action may stay on one line.

Acceptable:
```php
$a = $b = array();

if ($i == 1) echo "XX";

if ($i == 1) {
	echo "XX";
}
```

Not acceptable:
```php
$a = array(); $b = array();

if ($i == 1)
	echo "XX";

if ($ready) { prepare(); if ($hasWork) run(); }
```

**Why:** A brace-less body on its own line is a common source of bugs — a later edit that adds a second statement assuming it's still inside the block silently falls outside it instead. Requiring braces whenever the body isn't inline removes that trap.

**How to apply:** Prospective-only, plus the same enclosing-block scope as [Whitespace and indentation](feedback_whitespace_and_indentation.md) / [Include paths](convention_include_paths.md): apply to new code, and to any brace-less multi-line control structure inside a block you're already editing. Don't sweep the rest of the file just to add braces.

**Enforced by:** The `php-statements` guardrail checks new PHP lines for multiple statement terminators. Review checks indentation and the layout of control blocks.
