# Vendored from arabic-kit

These files are copies of [arabic-kit](https://github.com/malik7mb7/arabic-kit) v0.1.2 (`php/src/`, MIT, by malik7mb7), so this package needs no second Composer dependency.

The only change from the original is line 5 of each file: `namespace ArabicKit;` is `namespace ArabicPdfKit\ArabicKit;`, so the copies never clash with a separate install of arabic-kit. Nothing else differs.

| File | Used for | sha256 at arabic-kit v0.1.2 (before the namespace change) |
|---|---|---|
| `Text.php` | Latin and Arabic digits in amounts | `5946900e94d02faaccde2905b8d1df7d05bcf5d2131b2759f7d6d2a74e167067` |
| `Words.php` | The amount in words | `dda3d0167b0826449206936d513dc121dc084029fd340c9b6103152dd5ac4c7d` |
| `Currencies.php` | Currency decimals and nouns | `d4f33df21aa9b14305cefb62d368e0a54b369a79d2d5ddbf8ecb6b1ccbd86c19` |
| `Hijri.php` | The Hijri date | `082224d6fe49c7af448537ec32d02d21ccc6b5fa33024e13c3f13c088327b380` |

`tests/run.php` ("arabic-kit copy: every file is arabic-kit v0.1.2 ...") puts the original namespace back and checks these hashes, so an edit here fails the tests. Fix behaviour in the calling code, not in these files.

To update: copy the four files from a newer arabic-kit tag (`git show vX.Y.Z:php/src/Words.php`), change only the namespace line, put the new hashes in `tests/run.php` and in this file, and run `composer test`.
