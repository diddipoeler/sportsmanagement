# Joomla 5/6 RC2 readiness

This is a release-readiness checkpoint, not a public release announcement.
The evidence below covers commit [40e188e61d532fbade09ad7b71ba3fc32be271a6](https://github.com/diddipoeler/sportsmanagement/commit/40e188e61d532fbade09ad7b71ba3fc32be271a6), checked on 2026-12-30. It does not certify later commits.

## Verified candidate evidence

- [Installation package run](https://github.com/diddipoeler/sportsmanagement/actions/runs/52784774542): passed.
- [Real installation and split candidate run](https://github.com/diddipoeler/sportsmanagement/actions/runs/52784774703): all eight jobs passed (Joomla 5 and 6; full and split; reinstall and upgrade).
- [Experimental reduced installation run](https://github.com/diddipoeler/sportsmanagement/actions/runs/52784774172): all four jobs passed (Joomla 5 and 6; reinstall and upgrade).
- [Verified split artifact](https://github.com/diddipoeler/sportsmanagement/actions/runs/52784774703/artifacts/18256255780): both inner ZIPs were independently downloaded, checked for archive integrity, and matched their included SHA-256 values.
- Component and module package manifests both declare version 4.25.00 in this artifact. Their independent versioning remains unchanged. A new public RC2 identity must be selected and verified before public release; do not activate the update feeds or reuse an ambiguous public release identity.

## Package inventory

| Item | Observed |
| --- | ---: |
| Entries in full ZIP | 6,987 |
| Native site HTML view classes | 70 |
| Native administrator HTML view classes | 111 |
| Site modules with services/provider.php | 29 |
| Administrator Quickicon module with services/provider.php | 1 |
| Plugins with services/provider.php | 8 |
| Reviewed legacy paths retired from source | 1,193 |
| Hash-guarded component upgrade cleanup entries | 855 |
| Cleanup entries incorrectly still in full ZIP | 0 |
| Modules with hash-guarded upgrade cleanup rules | 22 |

The source audit inventory and ZIP duplicate audit are linked from the installation package run. The duplicate inventory found 220 identical-content groups (1,087 additional entries; 1,255,638 uncompressed bytes). Those entries are not automatically safe to delete. Many are directory-protection index files, media with configurable paths or third-party assets. The standard package still retains compatibility paths.

The current native team-plan layout calls matches_native; the older layout pair and forwarding files remain for compatibility. The history icon remains referenced by legacy team-plan and native results layouts; the old print image is still referenced by an administrator helper. The prediction-entry PNG has no literal reference in the inspected archive, but out-of-package overrides and stored/custom references were not audited. No new file deletion is justified solely by that observation.

## Release gate

At the checkpoint, 67 of 72 triggered workflow runs succeeded, four failed, and one was skipped. The failed groups were PHP function documentation (two workflow runs), the shared document asset fixture, and the isolated UEFA template fixture. This follow-up adds the missing function documentation and updates the fixtures for the new icon and asset behavior. Its new frontend gate precedes the installation matrix; the new commit must pass again.

Before approving the public RC2 release:

- [ ] Pass the native frontend preflight on PHP 8.2, 8.3 and 8.4.
- [ ] Repeat all eight Joomla 5/6 real installation checks on the final source commit.
- [ ] Verify remaining repository CI checks, both split package hashes, and the new artifact's release identity.
- [ ] Review representative pages in a browser with actual project data, including team plans, current/all-time rankings, profiles, prediction entry, tournament navigation, and backend uploads.
- [ ] Retain compatible legacy files until source, dynamic, installer, stored configuration and override usage has been reviewed.
- [ ] Approve the version/tag and public release. Keep update feeds inactive until the public assets have been verified.

## RC2 version checkpoint

- Component: 4.25.01; installer fallback, changelog and additive no-op SQL marker synchronized.
- Module package: 4.25.00, independently maintained. The verified RC1 and pre-versioning component-refresh module ZIPs were byte-identical (SHA-256 `5adfc188466eca115fce83c401d19b9ba59d2e9f82286a14528882748064c0b8`).
- The PHP 8.2/8.3/8.4 frontend preflight passed at revision `ce37b4dbdc799c8f510f7dd05a8c0a2a0798b86a`. All release gates must pass again on the versioned revision.
- Existing upgrade scenarios cover 4.24.03 and reinstall. Two new direct RC1 upgrades (Joomla 5 and Joomla 6) use the published, checksum-pinned installers, preserve representative sports data and module settings/files, and run the native frontend HTTP tests. The release gate must match both direct-upgrade receipts to the candidate split ZIPs. Results pending.
- Automatic update feeds remain inactive; the candidate is not a public release.
