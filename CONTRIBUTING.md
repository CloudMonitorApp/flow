# Contributing

## Local Setup

1. Install dependencies:
   ```bash
   composer install
   ```
2. Run tests:
   ```bash
   composer test
   ```

## Contribution Rules

- Keep package scope focused on CI and GHCR publishing only.
- Do not add deployment logic (SSH, rsync, DigitalOcean, firewall, or server mutation).
- Add or update tests for behavior changes.
- Keep generated workflows ACT-aware for local execution.
- Preserve Laravel Flow managed marker behavior in update flows.
- Ensure public classes and methods include useful PHPDoc.

## Pull Requests

- Include a concise description of behavior changes.
- Mention command UX impacts when applicable.
- Confirm tests pass before opening or updating a PR.
