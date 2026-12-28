# OptiGo Tasks

A lightweight, self-hosted project manager for one person or a small team. Create a Project, add Tasks, and move them across a board from Backlog to Done.

- [Install on Umbrel](#install-on-umbrel)
- [Install with Docker Compose](#install-with-docker-compose)
- [Set up email](#set-up-email)
- [Help someone who is locked out](#help-someone-who-is-locked-out)
- [Build the image yourself](#build-the-image-yourself)

After installing, create your account straight away. Only the first person can sign up freely. After that, people join through an Invitation to a Project.

## Install on Umbrel

You need umbrelOS 2.0 or later.

1. In Umbrel's App Store, add this community store: `https://github.com/JamieBradders/optigo-umbrel-community-app-store`
2. Install **OptiGo Tasks** from it.
3. Open the app and continue past your browser's certificate warning, which is expected.

There is no key to create or file to edit. To send email, see [Set up email](#set-up-email).

If you open the app at another address, such as through a tunnel, set `APP_URL` to that address in the app's settings on Umbrel. Passkeys only work at that address.

## Install with Docker Compose

1. Make a folder and put this repository's [compose.yaml](compose.yaml) in it.
2. In that folder, create an encryption key:

    ```sh
    echo "APP_KEY=base64:$(openssl rand -base64 32)" >> .env
    ```

    Keep a copy of the key somewhere safe. Without it, two-factor authentication and passkeys stop working for the people who use them.

3. Start the app:

    ```sh
    docker compose up --detach
    ```

4. Open <http://localhost:8080>.

### Settings

Settings go in the `.env` file next to `compose.yaml`. Run `docker compose up --detach` again after changing them.

| Setting           | Default                 | What it does                                                                                                                                        |
| ----------------- | ----------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_KEY`         | None, required          | Encrypts private data, such as two-factor secrets.                                                                                                  |
| `APP_PORT`        | `8080`                  | The port the app is available on.                                                                                                                   |
| `APP_URL`         | `http://localhost:8080` | The full address people open the app at. Passkeys only work at this address, and need HTTPS unless it is `localhost`.                               |
| `APP_VERSION`     | Set in `compose.yaml`   | The version to run.                                                                                                                                 |
| `TRUSTED_PROXIES` | None                    | The IP address or range of your HTTPS proxy, if you use one. Separate several with commas. Never name one that other people can send requests from. |

The settings for email are [below](#set-up-email).

### Updating

Download the new `compose.yaml`, or set `APP_VERSION` in `.env`, then run `docker compose up --detach`. The app backs up its database before updating it, and keeps the three newest backups in `/data/backups` inside the container. Uploaded images are not in those backups.

## Set up email

Email is optional, and needs version 0.2.0 or later. The app uses it for Invitations and password reset links. Without it, a Project's Owner can copy an Invitation's link and send it themselves, and you can [help someone who is locked out](#help-someone-who-is-locked-out) from a terminal.

Any provider that offers SMTP works:

| Setting             | Postmark                     | Resend                       | Other providers                   |
| ------------------- | ---------------------------- | ---------------------------- | --------------------------------- |
| `MAIL_HOST`         | `smtp.postmarkapp.com`       | `smtp.resend.com`            | Such as `smtp.fastmail.com`       |
| `MAIL_PORT`         | `587`                        | `587`                        | Usually `587`, sometimes `465`    |
| `MAIL_USERNAME`     | Your server API token        | `resend`                     | Usually your email address        |
| `MAIL_PASSWORD`     | The same server API token    | Your API key                 | Your password, or an app password |
| `MAIL_FROM_ADDRESS` | An address you can send from | An address you can send from | Usually your email address        |

Email turns on once both `MAIL_HOST` and `MAIL_FROM_ADDRESS` are set. If you can, use a key that can only send email, or an app password.

### On Umbrel

Fill in the fields above in the app's settings on Umbrel. The password may be visible to anyone who can open those settings.

### With Docker Compose

Add the settings to `.env`, with single quotes around the username and password in case they contain special characters:

```sh
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME='you@example.com'
MAIL_PASSWORD='your password or API key'
MAIL_FROM_ADDRESS=tasks@example.com
```

Then run `docker compose up --detach`. Emails come from "OptiGo Tasks" unless you also set `MAIL_FROM_NAME`.

### Check that it works

In the app, open **Account settings > Profile** and press **Send test email**. If it fails, the app tells you what to check, and its log has more detail. With Docker Compose, run `docker compose logs web` to see the log.

The app never sends a password over an unencrypted connection to another machine, and it refuses mail servers with a self-signed certificate.

## Help someone who is locked out

If someone forgets their password and the app can't email them, whoever runs the install can make them a link for choosing a new one. This needs version 0.2.1 or later, and works whether or not email is set up.

1. Open a terminal:
    - **On Umbrel**, go to **Settings > Advanced settings > Terminal**, choose **App**, then **OptiGo Tasks**.
    - **With Docker Compose**, open one in the folder that holds `compose.yaml`.
2. Run the command with the email address they sign in with. On Umbrel:

    ```sh
    php artisan optigo:reset-password alex@example.com
    ```

    With Docker Compose:

    ```sh
    docker compose exec web php artisan optigo:reset-password alex@example.com
    ```

3. Send them the link it prints, privately. Anyone who has it can choose the password. It works once, for 60 minutes, and only in a browser that is signed out of the app.

The link starts with `APP_URL`, so check that setting if the link doesn't open.

If they have also lost the device they use for two-factor authentication, add `--disable-two-factor` to the end of the command. That turns two-factor authentication off straight away, so ask them to use the link soon and then set it up again.

## Build the image yourself

This runs the code in this repository instead of the published image. It keeps its settings in `.env.docker`, so a development `.env` is neither used nor changed.

```sh
echo "APP_KEY=base64:$(openssl rand -base64 32)" > .env.docker
docker compose --env-file .env.docker -f compose.yaml -f compose.build.yaml up --build
```

Every setting above works here too, in `.env.docker`. Run the second command again after changing one. The first command replaces the whole file, so only run it once.

## Licence

[AGPL-3.0](LICENSE)
