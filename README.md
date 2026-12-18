# GemiChat — MCPE 0.15.10 PHP Source Code

[![MCPE](https://img.shields.io/badge/MCPE-0.15.10-brightgreen)](#compatibility) [![PocketMine API](https://img.shields.io/badge/PocketMine--MP%20API-2.0.0-blue)](#compatibility) [![PHP](https://img.shields.io/badge/PHP-based-777BB4?logo=php&logoColor=white)](#) [![Chat Only](https://img.shields.io/badge/Plugin-Chat%20Only-informational)](#chat-only--no-server-control) [![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](#license)

**GemiChat** is a PHP-based chat plugin for Minecraft: Pocket Edition **0.15.10** servers running PocketMine-MP API **2.0.0**. This GitHub repository contains the plugin's PHP source code.

Type a message with `/gemichat <message>` and receive Gemini's text reply in your in-game chat.

> [!IMPORTANT]
> **GemiChat is a chat-only plugin.** It is not an administration tool, player-control plugin, world editor, or server-management system. Gemini's reply is displayed as text; it is never executed as a server command.
>
> This release is intended **only for MCPE 0.15.10 servers using PocketMine-MP API 2.0.0**. It is not advertised as compatible with newer PocketMine-MP or other MCPE versions.

## Features

- Chat with Gemini AI from your MCPE server.
- One player command: `/gemichat <message>`.
- Receive Gemini's response in your own in-game chat.
- Sends requests asynchronously.
- 15-second default per-player cooldown.
- Maximum of 3 simultaneous pending requests.
- Configurable Gemini model, timeout, cooldown, prompt length, and response token limit.
- DNS-over-HTTPS fallback for supported PHP/cURL environments when normal DNS resolution fails.
- Bundled CA certificate file for verified HTTPS connections.

## Chat only — no server control

GemiChat has one purpose: **send a player's text prompt to Gemini and show Gemini's text response to that player.**

It does **not**:

- Grant, remove, or change OP status.
- Grant or revoke administrative privileges.
- Change a player's game mode, inventory, health, position, or permissions.
- Teleport, kick, ban, or otherwise control players.
- Execute console commands or run commands suggested by Gemini.
- Place, break, or edit blocks, or modify worlds.
- Change server settings or manage the server.

The only command registered by this plugin is `/gemichat`. Its `gemichat.command` permission node is only for access to that chat command (default: `true`); **it does not grant OP or server-administration powers**.

When a player joins, the plugin sends a short chat notice explaining how to use `/gemichat`. On first startup, it also creates its own plugin configuration and extracts its CA certificate into the GemiChat data folder. These are plugin support files; they are not changes to the world, players, or server settings.

## Compatibility

| Component | Target |
|---|---|
| Minecraft | **Pocket Edition 0.15.10 only** |
| Server software | PocketMine-MP (legacy 1.6dev line) |
| PocketMine-MP API | **2.0.0** |
| Plugin version | 1.2.2 |
| Language | PHP |
| AI service | Google Gemini API |

## Source Code

This repository is for the **PHP source code** of GemiChat. The main plugin files are:

- `src/gemichat/GemiChat.php` — plugin entry point and chat command handling.
- `src/gemichat/GemiChatRequestTask.php` — asynchronous Gemini request handling.
- `plugin.yml` — plugin metadata and command/permission declaration.
- `resources/config.yml` — default plugin configuration.
- `resources/cacert.pem` — CA certificates used for HTTPS verification.

## Download

**Download the compiled PHAR:**

[![Download GemiChat PHAR](https://img.shields.io/badge/Download-GemiChat%20PHAR-1684D8?style=for-the-badge)](https://www.mediafire.com/file/fzwvtmggyhc3g3p/GemiChat_DarkRot_Fixed_v1.2.2.phar/file)

[Download GemiChat_0.15.10_.phar from MediaFire](https://www.mediafire.com/file/fzwvtmggyhc3g3p/GemiChat_Made_By_Dark_Rot_v1.2.2.phar/file)


## How to setup this plugin

### Requirements

- A PocketMine-MP server for **MCPE 0.15.10** using **API 2.0.0**.
- Internet access from the device running the server.
- A valid Gemini API key.
- PHP cURL support. The DNS fallback also requires `CURLOPT_RESOLVE` support in the PHP/cURL build.

### Installation

1. Stop your PocketMine-MP server.
2. Download the GemiChat `.phar` from the MediaFire link above.
3. Copy the `.phar` file into your server's `plugins` folder.
4. Start the server once. GemiChat will create its plugin data folder and default `config.yml`.
5. Stop the server and open `plugins/GemiChat/config.yml`.
6. Add your Gemini API key to the `api-key` setting.
7. Save the file and start the server again.
8. Join the server and try this command:

   ```text
   /gemichat Hello!
   ```

GemiChat sends your message to Gemini and returns the AI's text response in your in-game chat.

### Configuration

The default `plugins/GemiChat/config.yml` looks like this:

```yaml
api-key: ""
model: "gemini-3.8-flash"
timeout-seconds: 60
cooldown-seconds: 15
max-prompt-length: 300
max-output-tokens: 512
```

| Setting | Default | Purpose |
|---|---:|---|
| `api-key` | Empty | Your Gemini API key. Required for requests. |
| `model` | `gemini-3.8-flash` | Primary Gemini model ID. |
| `timeout-seconds` | `60` | Request timeout (5–120 seconds). |
| `cooldown-seconds` | `15` | Delay between a player's requests. |
| `max-prompt-length` | `300` | Maximum prompt length in characters. |
| `max-output-tokens` | `512` | Maximum response tokens requested. |

**Keep your API key private.** Do not upload a configured `config.yml` containing your key to a public GitHub repository or share it with other players.

## Command

| Command | Description |
|---|---|
| `/gemichat <message>` | Ask Gemini a question and receive its text reply in chat. |

No other player-management or server-control commands are added by GemiChat.

## Troubleshooting

**GemiChat says the API key is missing**  
Open `plugins/GemiChat/config.yml`, add a valid key under `api-key`, save, and restart the server.

**The plugin cannot connect to Gemini**  
Check the server device's internet connection, API key, model availability, and Google API access. Confirm that PHP cURL and `CURLOPT_RESOLVE` are available if the normal DNS resolver is failing.

**The command says you do not have permission**  
Check whether your server's permission setup allows the `gemichat.command` permission node. This node only controls access to `/gemichat`; it is not an OP permission.

**The request times out or the service returns an error**  
Check the network connection, API key, selected model, and Gemini API availability/usage limits.

## YouTube Tutorial

**Tutorial is coming soon on my YouTube channel!**

Subscribe to **Dark Rot** for MCPE,Among Us more. content, 

[![Dark Rot YouTube Channel](https://img.shields.io/badge/YouTube-Dark%20Rot-red?style=for-the-badge&logo=youtube)](https://youtube.com/@darkrot7371?si=9H6Xu2wCCSwf17CO)

[Visit Dark Rot on YouTube](https://youtube.com/@darkrot7371?si=9H6Xu2wCCSwf17CO)

## Creator

**Dark Rot**  
A new Youtuber. (me) who makes among us videos and more gaming videos like mcpe Polyfield etc. also will make js mod for mcpe 0.15.10 and mcpe 0.15.10 server plugin like Gemichat
## Support the project

If GemiChat is useful to you, please consider giving this repository a ⭐ **Star**. Your support helps more MCPE players discover the plugin and encourages future development.


## License

This project is licensed under the **MIT License**.
