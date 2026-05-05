# Perfex CRM Codebase Analysis

## 1. Technology Stack
- **Language:** PHP (Minimum required version: 7.2.5)
- **Framework:** CodeIgniter 3.1.11
- **Database:** MySQL (using `mysqli` driver)
- **Frontend Tools:** Grunt (for task automation like minification, concatenation), PostCSS, Autoprefixer
- **Dependency Management:**
  - **Composer:** Handles PHP dependencies (Twilio SDK, Stripe, PHPMailer, Guzzle, etc.)
  - **NPM:** Handles development tools (Grunt and its plugins)

## 2. Directory Structure
- `application/`: Contains the core application logic.
  - `config/`: Configuration files (database, routes, autoload, etc.).
  - `controllers/`: Request handlers. Sub-divided into `admin/` for the back-office.
  - `core/`: Base classes and framework extensions (e.g., `App_Controller`, `AdminController`).
  - `models/`: Database interaction logic.
  - `views/`: HTML templates.
  - `libraries/`: Custom and third-party libraries.
  - `helpers/`: Utility functions.
- `assets/`: Publicly accessible static files (CSS, JS, Images, Plugins).
- `modules/`: Supports a modular architecture for extending CRM features (e.g., Backup, Surveys, Goals).
- `system/`: The CodeIgniter framework core files.
- `uploads/`: Destination for all user-uploaded files (attachments, profile images, etc.).
- `install/`: Installation wizard (should be removed after setup).

## 3. Core Architecture
### Base Controllers
- **`App_Controller`**: The base controller for the entire application. Handles environment checks, database reconnection, timezone setting, and autologin.
- **`AdminController`**: Extends `App_Controller`. Handles staff authentication, database upgrade requirements, and initializes admin-specific assets and menus.
- **`ClientsController`**: Extends `App_Controller`. Handles the public-facing client area, theme loading, and client-specific navigation.

### Hooks and Events
The application makes extensive use of CodeIgniter's hook system and a custom Action Hooks system (`application/third_party/action_hooks.php`) to allow modularity and extensibility without modifying core files.

### Database Interaction
Uses CodeIgniter's Query Builder and `CRM_Model` (extended from `CI_Model`). Models are located in `application/models/` and many are autoloaded.

## 4. Authentication & Authorization
- **Staff:** Managed via `Authentication_model` and protected by checks in `AdminController`.
- **Clients/Contacts:** Managed similarly but directed through `ClientsController`.
- **Permissions:** A robust role-based access control system (RBAC) is implemented, with permissions checked throughout the admin controllers and views.

## 5. Configuration and Setup
- **Main Config:** `application/config/app-config.php` (populated during installation).
- **Database:** `application/config/database.php` (links to constants defined in `app-config.php`).
- **Routing:** `application/config/routes.php` defines clear paths for admin and client areas.
- **Autoloading:** `application/config/autoload.php` loads essential libraries (`database`, `session`, `app`) and helpers on every request.

## 6. Key Features Discovered
- **Invoicing and Estimates:** Comprehensive sales module.
- **Project Management:** Tasks, milestones, and time tracking.
- **CRM/Leads:** Lead management and conversion.
- **Support System:** Ticket management with file attachments.
- **Modular System:** Ability to activate/deactivate modules.
- **Multi-currency and Localization:** Extensive support for different languages and currencies.
