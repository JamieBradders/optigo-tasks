# The encryption key can come from an install seed

Laravel needs a secret `APP_KEY` that is unique to each install and never changes. People installing OptiGo Tasks on Umbrel should not have to generate one, so when `APP_KEY` is not set we derive the key from `APP_SECRET_SEED`, by hashing it with SHA-256. On Umbrel that seed is `APP_SEED`, which stays the same across restarts, updates and full restores. An explicit `APP_KEY` always wins, and is what plain Docker installs use.

## Considered Options

- **Generate a key on first start and store it beside the database**: works anywhere, but adds a secret file that can be lost, or copied along with the data it protects.
- **Use the seed directly as the key**: Umbrel's seed is longer than the 32 bytes our cipher needs. Cutting it to fit ties us to its exact format.
- **Ask the user to set a key**: fine for plain Docker, but breaks the rule that Umbrel users never edit files or use a terminal.

## Consequences

- The derivation is permanent. Changing how the key is derived, or the Umbrel app ID that the seed depends on, gives every Umbrel install a new key. Sessions end, and stored two-factor secrets and recovery codes can no longer be read, so people using two-factor authentication are locked out. Passkeys use the key too.
- If it ever has to change, the old key must be supplied through Laravel's `APP_PREVIOUS_KEYS` so existing data stays readable. Passkeys would need checking separately.
- Restoring a full Umbrel backup keeps the key, because the device's seed is in it. Copying only this app's data to a different Umbrel does not.
