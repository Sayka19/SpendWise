# Third-party software used by SpendWise

SpendWise bundles or depends on the open-source components below. All use permissive licences that allow commercial use. Each bundled library keeps its own `LICENSE` file next to it in `assets/vendor/`, and the copyright notices at the top of the minified files must stay in place.

## Bundled in this repository (`assets/vendor/`)

| Component | Version | Licence | Copyright | Location |
|---|---|---|---|---|
| Bootstrap (CSS and JS) | 5.3.3 | MIT | The Bootstrap Authors | `assets/vendor/bootstrap/` |
| Bootstrap Icons | 1.11.3 | MIT | The Bootstrap Authors | `assets/vendor/bootstrap-icons/` |
| html2canvas | 1.4.1 | MIT | Niklas von Hertzen | `assets/vendor/html2canvas/` |
| jsPDF | 2.5.1 | MIT | James Hall and contributors | `assets/vendor/jspdf/` |
| Poppins font (via the Fontsource package 5.0.8) | - | SIL Open Font License 1.1 | The Poppins Project Authors | `assets/vendor/poppins/` |
| Noto Sans Bengali font (via the Fontsource package 5.0.8) | - | SIL Open Font License 1.1 | The Noto Project Authors | `assets/vendor/noto-sans-bengali/` |

## Python packages (installed with `pip install -r ml/requirements.txt`, not bundled)

| Package | Version tested | Licence |
|---|---|---|
| scikit-learn | 1.9.1 | BSD-3-Clause |
| pandas | 3.1.1 | BSD-3-Clause |
| NumPy | 2.5.5 | BSD-3-Clause (plus permissive licences for bundled parts) |
| SciPy | 1.18.1 | BSD-3-Clause |
| joblib | 1.6.0 | BSD-3-Clause |
| threadpoolctl | 3.8.0 | BSD-3-Clause |
| cloudpickle | 3.1.3 | BSD-3-Clause |
| narwhals | 2.29.0 | MIT |
| python-dateutil | 4.0.0 | BSD-3-Clause |
| tzdata | 2026.6 | Apache-2.0 |
| Python itself | 3.12 | PSF License |

## PHP library (bundled)

| Component | Version | Licence | Where |
|---|---|---|---|
| PHPMailer (sends password-reset e-mail through Gmail SMTP) | 6.9.3 | LGPL-2.1 | `includes/vendor/phpmailer/` (licence text included) |

## Run-time platform (not distributed with SpendWise)

Apache HTTP Server (Apache-2.0), PHP (PHP License), MariaDB (GPL-2.0). These are installed separately (for example through XAMPP) and are not modified or redistributed by this project.

## Research and data

The research papers listed in the project proposal were used as background reading only; no text, data or code from them is included. The training data was created for this project (a synthetic dataset and a hand-written list of expense items).
