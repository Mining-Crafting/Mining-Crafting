# Pterodactyl Stock Auto-Updater for Paymenter

**Automatically updates your product stock in Paymenter based on available RAM and Disk space in Pterodactyl nodes.**

Developed by **Bajtz - Fnetic.pl**

Current Version: `v2.2`

---

## Features

- Calculates product stock based on both available RAM, Disk and overallocation.
- Works with all products assigned to either specific Pterodactyl nodes _or locations_ (support for both methods).
- **Automatic detection of Pterodactyl SSO & BetterPterodactyl** (fallback to default Pterodactyl client).
- Sums stock from all available nodes and locations for products assigned to more than one.
- **Pure Paymenter extension** – no custom Artisan command required.
- Fully compatible with cron via Laravel scheduler for hands-free automation.
- Manual stock update via the "Manual Update" button in the extension tab.
- Possibility to exclude products from stock update.
- Possibility to set the stock update time in minutes.
- Convenient preview of estimated stock for each product and the latest stock updates (logs) in the extension tab.

---

## IMPORTANT INFORMATION

- If you used the first versions of PteroAutoStock or see the error "There are no commands defined in the "stock" namespace." enter crontab via **crontab -e** and delete the job associated with the PteroAutoStock command

---

## 🚀 Quick Installation Guide

### ⚡ Option 1 — Quick Install via Admin Panel

1. Go to:  
   **Paymenter Admin → Extensions → Available Extensions → Ready to Install / Upload**
2. Click **Upload Extension**
3. Select the `PteroAutoStockV2_2.zip` file and wait for the upload to complete
4. Once uploaded, click **Install**
5. Finally, enable the extension at:  
   **Extensions → PteroAutoStock → Enable**

---

### 🧩 Option 2 — Manual Installation (SSH / File Manager)

```bash
# 1. Create the extension directory
mkdir -p /var/www/paymenter/extensions/Others/PteroAutoStock

# 2. Upload and unzip the extension package
# (Make sure you're inside the directory containing the ZIP file)
unzip PteroAutoStockV2_2.zip -d /var/www/paymenter/extensions/Others/PteroAutoStock
```

Then, in your **Paymenter Admin Panel**:

1. Navigate to:  
   **Extensions → Available Extensions → Ready to Install / Upload → PteroAutoStock**
2. Click **Install**
3. After installation, go to:  
   **Extensions → PteroAutoStock → Enable**

---


## How It Works

- Reads product settings for each product (`node`, `memory`, `disk`, `location_ids`) from the settings table.
- If a product has a **node** set → stock is calculated from that specific node.
- If a product is assigned to one or more **locations** (`location_ids` as a JSON array) → stock is summed across all nodes in those locations.

### Backend autodetection

1. If **Pterodactyl SSO** exists in the extensions table → uses the PteroCore client.
2. Else if **Better Pterodactyl** exists → uses the PterodactylSSO client.
3. Otherwise → uses the standard Pterodactyl client.

- Fetches node and location resources from Pterodactyl using the configured API.
- Updates each product’s stock using the **minimum of free RAM and free disk** (per product requirements), per node or summed across all nodes in the location(s).

---

## Troubleshooting

- Ensure your Paymenter ↔ Pterodactyl integration is configured (** Pterodactyl SSO / Better Pterodactyl / default Pterodactyl**).
- Verify each product has valid **memory**, **disk**, and either **node** or **location_ids**.
- Confirm the cron for `schedule:run` is active.
- Check Laravel logs:
    storage/logs/laravel-0000-00-00.log
---

## Usage

You are allowed to use and modify the command, but **resale, redistribution, or public sharing is strictly prohibited.**

## Contact & Support

Need help?
Feel free to write on https://dc.fnetic.pl or https://discord.gg/9uJtYAZMJr