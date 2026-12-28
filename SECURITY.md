# Security Policy

Report vulnerabilities through the [GitHub security advisory](https://github.com/usamamuneerchaudhary/budgie/security/advisories/new) form rather than a public issue.

Include the affected version, a minimal reproduction, and the relevant configuration with any secrets removed.

Budgie never records query bindings. URLs are stored without their query string, and tokens in the path are masked. Literal values in raw SQL are replaced before a query is logged or stored, except double-quoted strings, which most databases read as column names. The Filament widgets show breaches from every user of the app: limit them with `BudgiePlugin::make()->authorize()` on panels that customers can open.
