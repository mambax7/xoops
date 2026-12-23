![alt XOOPS CMS](https://xoops.org/images/logoXoops4GithubRepository.png)
# XOOPS Security Policy

XOOPS takes the security of our software products and services seriously, which includes all source code repositories managed through our GitHub organizations. 
This documentation provides guidelines and standard procedures regarding maintaining security with our software.

## Supported Versions

| Version  | Status              | Bug fixes until      | Security fixes until  |
|----------|---------------------|----------------------|-----------------------|
| 2.7.x    | Current             | 6 months after 2.8.0 | 12 months after 2.8.0 |
| 2.5.11.x | Security fixes only | Ended 2026-11-15     | 2027-05-15            |
| < 2.5.11 | Not supported       | Ended                | Ended                 |

The first stable release of a new line sets the end dates for the line before it:
bug fixes end 6 months after that release, and security fixes end 12 months after it.
Fixes needed to run on supported PHP versions are included until the security fixes end.

XOOPS 2.7.0, released on 2026-05-15, sets the dates for 2.5.11.x. XOOPS 2.8.0 will
set the dates for 2.7.x. Later releases do not change dates that are already set.

Only the latest release in each line is supported. Please upgrade to it before
reporting an issue.

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub issues.**

Instead, please report (suspected) security vulnerabilities privately, in one of two ways:

* **[The private report form on GitHub](https://github.com/XOOPS/xoops/security/advisories/new)**
  (preferred). One form serves all XOOPS versions; please state the affected version in your report.
* **Email to [security@xoops.org](mailto:security@xoops.org)**, if you do not have a GitHub account.
  Please name the affected XOOPS version in the subject line.

You will receive a response from us within 48 hours. If the issue is confirmed, we will release a
patch as soon as possible depending on complexity, and you'll receive a credit in our changelog.

Please use a descriptive title for your report. After the initial reply to your report, the security
team will endeavor to keep you informed of the progress being made towards a fix and announcement.

In addition, please include the following information along with your report:

* Your name and affiliation (if any).
* A description of the technical details of the vulnerabilities. It is very
  important to let us know how we can reproduce your findings.
* Type of issue (e.g., buffer overflow, SQL injection, cross-site scripting, etc.)
* Full paths of source file(s) related to the manifestation of the issue
* The location of the affected source code (tag/branch/commit or direct URL)
* Any special configuration required to reproduce the issue
* Step-by-step instructions to reproduce the issue
* Proof-of-concept or exploit code (if possible)
* Impact of the issue, including how an attacker might exploit the issue

This information will help us triage your report more quickly.
