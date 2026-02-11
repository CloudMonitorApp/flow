# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

- Added production-ready Laravel package architecture for workflow generation.
- Added `flow:install`, `flow:update`, `flow:doctor`, and `flow:test` commands.
- Added project detection for Pest/PHPUnit, PHPStan/Larastan, Pint, Node/Vite, workflows, and branch conventions.
- Added workflow rendering with ACT-aware GHCR behavior and managed marker support.
- Added idempotent workflow writer with dry-run, force handling, and backups.
- Added `ProcessRunner` abstraction with system implementation for `flow:test`.
- Added unit and feature test coverage for detection, rendering, command behavior, and regressions.
- Documented usage, boundaries, and contribution workflow.
