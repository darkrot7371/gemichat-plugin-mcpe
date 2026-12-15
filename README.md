# GemiChat 1.2.2 — PocketMine-MP API 2.0.0 (MCPE 0.15.10)

This build targets PocketMine-MP 1.6dev servers reporting API 2.0.0, commonly used for Minecraft: PE 0.15.10. It is a compatibility conversion of the supplied GemiChat 1.2.2 source.

## Install

1. Stop the PocketMine server.
2. Back up the existing `plugins/GemiChat/` data folder if it contains a config/API key.
3. Remove or move the old GemiChat PHAR from `plugins/` so that only one GemiChat copy is loaded.
4. Copy `GemiChat_0.15.10_API2.0.0.phar` into `plugins/`.
5. Start the server once. The plugin creates its data folder and `config.yml`.
6. Stop the server, put your Gemini API key in the generated `config.yml` under `api-key`, then start the server again.
7. Run `/gemichat Hello` in chat or console.

Do not share the API key or upload the configured `config.yml`.

## Network note

The plugin first tries PHP's normal DNS resolver. If that fails, it attempts DNS-over-HTTPS using cURL `CURLOPT_RESOLVE`, and keeps TLS certificate and hostname verification enabled. This requires the PHP/cURL build to provide `CURLOPT_RESOLVE` and to be able to make HTTPS connections. The bundled `cacert.pem` is extracted into the plugin data folder at startup.

If `/gemichat` still fails with a network/certificate error, this is separate from the API-version conversion. The server's cURL/TLS capabilities and network path need to be diagnosed; the plugin deliberately does not disable TLS verification.

## Compatibility/testing

- Manifest API target: `2.0.0`.
- PHP source syntax was checked with the build environment's PHP CLI.
- PHAR contents, plugin manifest, and SHA-256 signature were checked after packaging.
- It has not been executed inside the user's Android PocketMine server, so runtime network success cannot be guaranteed from the build environment.

## Chat messages and timeout

- `/help` lists `/gemichat` with the description: `Ask Gemini anything.`
- Every joining player receives a green notice: `GemiChat is enabled! Use /gemichat <message> to ask Gemini anything.`
- `timeout-seconds` accepts values from 5 to 120. The previous build silently capped it at 30 seconds; this build allows a configured value of 100 seconds.
- The Gemini request uses HTTP/1.1 and disables `Expect: 100-continue` for compatibility with older Android cURL builds. It does not automatically resend a timed-out POST, to avoid accidentally sending duplicate paid API requests.
