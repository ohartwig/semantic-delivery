# Changelog

This package continues `moselwal/semantic-delivery` (last release 3.1.9) as
`koh/semantic-delivery` with a fresh history. Releases from 3.2.0 on are listed here.

## [3.8.1](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.8.0...v3.8.1) (2026-12-24)

### :bug: Fixes

* stricter outbound requests, remove unused parts ([d7e93dd](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/d7e93ddcb7bc314791c3e34c41453bae377ce57c))

### :white_check_mark: Tests

* cover sign-in detection, media type and what distributors send ([daaa69d](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/daaa69d0439996fc6853fb68dabef08dd12f5b65))

### :repeat: Continuous Integrations

* make security scanning a gate on this Tier A repository (I-804) ([f530052](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/f530052b2e7db591947245ee593d4df65fac2cd9))

### :repeat: Chores

* **deps:** update lefthook hook images ([6609033](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/6609033d898622e71530bfa917cc618d888d421a))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.4.143-8.5 ([d0641c5](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/d0641c5ad72cf79ec9c1c8606a6cd7ae00384c2c))

## [3.8.0](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.7.0...v3.8.0) (2026-12-20)

### :sparkles: Features

* dispatch MarkdownFrontMatterEvent for Markdown renditions ([6e715a2](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/6e715a21583d35b95a2374d92a780291fa0dd789))

### :repeat: Continuous Integrations

* GitHub token for the mirror from OpenBao ([376d26d](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/376d26d09f42c763d82faf44c9bf7b83319bbd53))

### :repeat: Chores

* **deps:** update lefthook hook images ([bff5131](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/bff513109ce3e18ffc7b4873cdc2023400cb5707))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.4.77-8.5 ([a2a6dc2](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/a2a6dc202e73b05be92ecf92a8b8cf09d41c46f5))

## [3.7.0](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.6.0...v3.7.0) (2026-12-08)

### :sparkles: Features

* **markdown:** advertise the Markdown alternate, honour Accept quality, send Content-Signal ([ecef0e7](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/ecef0e769c66133ace19c5e8c49246dee606aea7))

### :repeat: Chores

* **deps:** update lefthook hook images ([814211e](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/814211ed21be7685704f8b67705c29708fde1aab))

## [3.6.0](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.5.0...v3.6.0) (2026-12-02)

### :sparkles: Features

* **distribution:** hand ticked pages to the portal through a distribution feed ([5c3398d](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/5c3398dbff2ac8d0b51ff524c19a9fda5208a165))

### :repeat: Chores

* **deps:** update lefthook hook images ([6483e60](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/6483e60d978b427de73641c28b5778455425b7ce))

## [3.5.0](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.4.0...v3.5.0) (2026-11-28)

### :sparkles: Features

* **digest:** optional open and click tracking through Listmonk ([a8d34ec](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/a8d34ec1d819a8e8911d22a9c66f7353d2a20fec))

### :bug: Fixes

* **digest:** keep the untracked post links escaped ([644b17b](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/644b17b4a9e4c96f9613e24568dc18d288f20910))

## [3.4.0](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.3.0...v3.4.0) (2026-11-27)

### :sparkles: Features

* **digest:** add topic editions to the newsletter digest ([b0b2e3d](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/b0b2e3df3f6fb4ea5d24f7f0fb913bcdd3a92d69))

## [3.3.0](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.7...v3.3.0) (2026-11-27)

### :sparkles: Features

* **digest:** create the weekly newsletter digest as Listmonk drafts ([1224758](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/1224758ccee6f7c4dff57bbfac4aabc82998778c))

### :bug: Fixes

* **digest:** reference the secret resolver without requiring it ([546e9af](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/546e9afafa2c61dd177a6d4e36090c2321eacf6d))

### :white_check_mark: Tests

* **digest:** pin teaser cutting and Listmonk client edge cases ([7b3e832](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/7b3e832231ebb2769e7603b321677e72024360cb))
* **digest:** cover the setting ranges and subject keys ([26f284e](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/26f284efa518e40f633980380d4dee323490a526))

### :repeat: Chores

* **deps:** update lefthook hook images ([9d3eb49](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/9d3eb49708582e7de6cb68414a4b0ba4fc88871e))
* **repo-templates:** sync ([e20f893](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/e20f8936ea5d2b6c3d813f0d18082fc27a04a34f))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.246-8.5 ([56f9722](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/56f9722c633d2353a4a1f3f3c1ab86af87949a46))
* **repo-templates:** sync ([5773182](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/57731826932da9f2fcef58a4293797d761cc5956))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.173-8.5 ([d18bb97](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/d18bb9701e89ac53b6156843c0bed5f6e537674c))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.172-8.5 ([05a8fa7](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/05a8fa70322f6380995836c441dad61dca59d491))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.171-8.5 ([bb78e32](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/bb78e3201b56e42b44258d13005d7b720c433f0a))

## [3.2.7](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.6...v3.2.7) (2026-11-08)

### :bug: Fixes

* **persistence:** skip the write when channel content is unchanged ([2413044](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/24130449ca254d1aaf193c8f71f372c2b78c8671))

### :white_check_mark: Tests

* **infection:** run mutation testing on the Unit suite only ([6c7887d](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/6c7887d55c1bd4b86534a83ca39712a357ed5a59))

### :repeat: Chores

* **repo-templates:** sync ([78500b6](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/78500b6031f1e0b23273e881e7ee64f6ae8adbef))
* **repo-templates:** sync ([02ceb60](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/02ceb60135a4898fc4cd586769f14f6fa5dc70a1))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.150-8.5 ([ca88b2a](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/ca88b2a7d4ddac49094dfa32ced8532739e4731c))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.149-8.5 ([6ed6075](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/6ed607558cfee6919360c7ec3d7d9d26bdf85dd6))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.148-8.5 ([ea882c8](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/ea882c89f916ddf229a981e17c621b153ca2c6f9))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.147-8.5 ([46e136c](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/46e136cf4616bee72df45ba7d115cd82137821af))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.146-8.5 ([f2dfd17](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/f2dfd17fa60a1e20578c86974963bf13bb83fe0b))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.144-8.5 ([52bdfe1](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/52bdfe1cec51efe92c43df7ceb15def7385a28fd))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.143-8.5 ([bdd3cc3](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/bdd3cc377093672497c5e512fc823c2c8c2b0fc8))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.142-8.5 ([8232741](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/82327412d2a87ad7652cd4823e270dce81a738e0))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.139-8.5 ([553ddf7](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/553ddf7ae3de7a3765930a7b4402988ab1c1e4ae))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.138-8.5 ([f67fb13](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/f67fb132cc580aa95e3b9ba78478905638afe51d))
* **deps:** update dependency registry.ole-hartwig.eu/devops/images/franken-php/ci to v3.2.137-8.5 ([485264e](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/485264e56b50a1d47060f324e555bddac8b8ccec))
* **repo-templates:** sync ([eb63098](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/eb630980b5a35d61fde7809562b91fd52e2297eb))

## [3.2.6](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.5...v3.2.6) (2026-11-05)

### :bug: Fixes

* **test:** make test:infection start under PHPUnit 13 ([14e5b29](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/14e5b29a53f4025933c55429b2c4a6fdec3a9d5d))

## [3.2.5](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.4...v3.2.5) (2026-11-05)

### :bug: Fixes

* **security:** AUD-026 F01 — drop the platform credential settings no code reads ([362479c](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/362479cf1c8abd7ca4f74898fc3dce9338aa3291))

### :repeat: Chores

* **repo-templates:** sync ([ca5d747](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/ca5d74767acc035b3056ffb1eb4aad9bc724618b))
* **repo-templates:** sync ([e3f24b6](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/e3f24b697770d2fbdb4fd788dff180bfbf01ad42))
* **repo-templates:** sync ([4783a16](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/4783a16c7f6a20fbeac5f4890ad2cf2ce30debe5))

## [3.2.4](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.3...v3.2.4) (2026-10-30)

### :white_check_mark: Tests

* add a unit test suite for the delivery channels, transformers, distributors and middleware ([89ff090](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/89ff090337c04478cdab3aca3fae7a97b5009427))
* build the DI container in this repository's pipeline ([422068c](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/422068cece8d51d0cdc9216fe13125f81eb4e0a6))

### :repeat: Chores

* **repo-templates:** sync ([d7d0827](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/d7d08273464a155382207b9f87197842138c2b44))

## [3.2.3](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.2...v3.2.3) (2026-10-18)

### :bug: Fixes

* admit PHP 8.3 and test the floor on it ([2a0d021](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/2a0d02114131213c747bc9af82ceb8fedf58a2f3))
* **docs:** drop the link to a host that no longer exists ([d63c119](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/d63c1190ae0a0c6a91416785322311e4b523140a))
* **docs:** write the README in English throughout ([325f0bb](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/325f0bb6aab4831ddf4eeca580ffdfa831084bde))

## [3.2.2](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.1...v3.2.2) (2026-10-16)

### :repeat: Continuous Integrations

* drop the TER publish, Packagist is enough ([db22aa3](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/db22aa3b808d3530195a9755eb53cc4bd74e2932))
* publish releases to the TYPO3 Extension Repository ([b467b05](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/b467b0537fe3d38cb9712f695283a412f6fbe612))

### :repeat: Chores

* **repo-templates:** sync ([4fa00dc](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/4fa00dcb093c395ad193d1da73fee969a3206124))

## [3.2.1](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/compare/v3.2.0...v3.2.1) (2026-10-14)

### :repeat: Chores

* **repo-templates:** sync ([aba3e2b](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/aba3e2bb20ce26517b3d5df2d878c28bef0cfe69))

## [3.2.0] (2026-10-13)

### :boom: BREAKING CHANGES

* continue moselwal/semantic-delivery as koh/semantic-delivery

### :sparkles: Features

* continue moselwal/semantic-delivery as koh/semantic-delivery ([5d8f734](https://git.ole-hartwig.eu/ai-ready-platform/platform/semantic-delivery/commit/5d8f734518e9c47f5884ac1e8c47f54295638985))

