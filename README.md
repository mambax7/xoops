![alt XOOPS CMS](https://xoops.org/images/logoXoops4GithubRepository.png)
# XOOPS Core 2.8.x

[![CI](https://github.com/XOOPS/xoops/actions/workflows/ci.yml/badge.svg?branch=2.8.x)](https://github.com/XOOPS/xoops/actions/workflows/ci.yml?query=branch%3A2.8.x)
[![Software License](https://img.shields.io/badge/license-GPL-brightgreen.svg?style=flat)](docs/license.txt)
[![Coverage Status](https://img.shields.io/scrutinizer/coverage/g/XOOPS/xoops.svg?style=flat)](https://scrutinizer-ci.com/g/XOOPS/xoops/code-structure)
[![Quality Score](https://img.shields.io/scrutinizer/g/XOOPS/xoops.svg?style=flat)](https://scrutinizer-ci.com/g/XOOPS/xoops)
[![Latest Version](https://img.shields.io/github/release/XOOPS/xoops.svg?style=flat)](https://github.com/XOOPS/xoops/releases)

One repository, one branch per line: `2.5.x` (security fixes), `2.7.x` (current), `2.8.x` (in development), `4.x` to follow. The history goes back to 2014. Issue and pull request numbers up to #425 in 2.7 commit messages refer to the archived [XOOPS/XoopsCore27](https://github.com/XOOPS/XoopsCore27). The experimental 2.6.0 line is at [XOOPS/XoopsCore26](https://github.com/XOOPS/XoopsCore26).

> **Note:** This branch contains the core code of XOOPS 2.8.x. Our next generation is currently under development [See more info here](https://xoops.org/modules/publisher/item.php?itemid=6108).

To install XOOPS, use a package from the [releases page](https://github.com/XOOPS/xoops/releases). It includes all libraries.

The source code in this repository does not. After you download or clone it, install them with [Composer](https://getcomposer.org/), from the root folder:

```
cp composer.dist.json composer.json
cp composer.dist.lock composer.lock
composer install --no-dev
```

Leave out `--no-dev` if you want to run the tests. Use `composer install`, not `composer update`: it installs the versions that this source code was tested with. For more, see [htdocs/xoops_lib/README.md](htdocs/xoops_lib/README.md).

To install this version of XOOPS 2.8.x follow the instructions in [The XOOPS Install & Upgrade Guide](https://xoops.gitbook.io/xoops-install-upgrade/)

For more information on building a web site using XOOPS, visit the main [XOOPS Web Site](https://xoops.org).

## Awesome contributors:

<a href="https://github.com/XOOPS/xoops/graphs/contributors"><img src="https://opencollective.com/XoopsCore/contributors.svg?width=890" alt="XOOPS Core contributors" /></a>

## Contributing

Thank you for considering contributing to the XOOPS Project. See [CONTRIBUTING](CONTRIBUTING.md) file.

When your changes are complete and tested, send us a Pull Request on GitHub and we will take a look.


## Backers

Support us with a monthly donation and help us continue our activities. [[Become a backer](https://opencollective.com/XoopsCore#backer)]

<a href="https://opencollective.com/XoopsCore/backer/0/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/0/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/1/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/1/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/2/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/2/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/3/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/3/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/4/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/4/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/5/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/5/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/6/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/6/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/7/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/7/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/8/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/8/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/9/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/9/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/10/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/10/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/11/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/11/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/12/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/12/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/13/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/13/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/14/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/14/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/15/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/15/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/16/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/16/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/17/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/17/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/18/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/18/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/19/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/19/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/20/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/20/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/21/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/21/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/22/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/22/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/23/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/23/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/24/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/24/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/25/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/25/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/26/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/26/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/27/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/27/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/28/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/28/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/backer/29/website" target="_blank"><img src="https://opencollective.com/XoopsCore/backer/29/avatar.svg"></a>


## Sponsors

Become a sponsor and get your logo on our README on Github with a link to your site. [[Become a sponsor](https://opencollective.com/XoopsCore#sponsor)]

<a href="https://opencollective.com/XoopsCore/sponsor/0/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/0/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/1/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/1/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/2/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/2/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/3/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/3/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/4/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/4/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/5/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/5/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/6/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/6/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/7/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/7/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/8/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/8/avatar.svg"></a>
<a href="https://opencollective.com/XoopsCore/sponsor/9/website" target="_blank"><img src="https://opencollective.com/XoopsCore/sponsor/9/avatar.svg"></a>

A huge thank you to [JetBrains](https://www.jetbrains.com/) for supporting the development of this project with complimentary [PhpStorm](https://www.jetbrains.com/phpstorm/) licenses.

