# URANS

Unified Risk Assessment System for Neighboring Fishing Vessels

A decision support system for risk-based inspection and monitoring of neighboring fishing vessels and transshipment operations.

## Overview

URANS is developed to support Port State Measures (PSM) inspections by combining:

- Rule-based risk assessment
- Machine learning risk prediction
- Inspection history analysis
- Vessel and transshipment monitoring
- Risk-based inspection planning

The system provides risk classification (High, Medium, Low) and supports inspection officers in prioritizing inspection resources.

## Main Features

- Neighboring vessel registry
- Myanmar certified vessel management
- AREP data integration
- DOF1 / DOF2 integration
- PIR management
- Risk scoring engine
- Machine learning prediction
- Rule-based override engine
- Inspection dashboard
- Executive dashboard
- Audit trail and activity logs

## Technology Stack

- SB admin 2
- PHP 8.x
- MySQL / PostgreSQL
- jQuery
- Bootstrap 4
- DataTables
- Chart.js
- IIS Web Server

## User Roles

- Superuser
- Administrator
- Inspector
- Liaison Officer
- Neighboring Country User
- International Organization User
- Executive User

Liaison Officers and Neighboring Country Users share the Vessel Master Excel
import screen, template, and import/update pipeline. Import access does not grant
manual Vessel Master editing, vessel status changes, or license status changes;
those permissions remain separate.

## Project Structure

```
app/
controllers/
models/
views/
public/
uploads/
docs/
```

## Environment

### Demo

Internal demonstration environment

### Production

Department of Fisheries production environment

## Development

Important: all important POST forms must include `csrf_field()` and server-side POST handlers must verify the token with `csrf_verify()`.

```bash
git clone <repository>
```

```bash
git checkout main
```

## License

Department of Fisheries, Thailand