# Try the portal live (GitHub Codespaces)

> **No GitHub account? Use the live demo (nothing to install):**
> https://hp5hs5hy5t-arch.github.io/greenruya-support/docs/demo/
>
> It is the real portal with sample data, running inside your browser. Use Chrome or Edge. The first visit takes about 30 seconds.
> A screenshot tour is at https://hp5hs5hy5t-arch.github.io/greenruya-support/docs/

This opens a working copy of the portal with **sample data**. Nothing here is real, and nothing is sent by email.

## Start it
1. Click **Code** (green button on the repository page), then the **Codespaces** tab, then **Create codespace on main**.
2. Wait about two minutes the first time. The portal installs itself.
3. When it is ready, a browser tab opens by itself. If not, open the **Ports** tab at the bottom, find port **8099** and click the globe icon.

You will see a sign-in page with one button per sample person. Click a name to sign in as that person. (The real portal uses the company Microsoft account.)

## Who to sign in as
| Sign in as | Role | What to look at |
|---|---|---|
| Omar Ali | Super admin | Control panel, settings, trash, delete and edit buttons, activity log |
| Farah | IT assets | Second approval step, devices and photos, devices report |
| Ahmed Abdallah | Finance | Third approval step, finance page, payment methods, finance report |
| Saud Abalkhail | General manager | Reads everything except tickets |
| Layla Hassan | Employee | Raise a request or ticket, own profile |

## A good tour (10 minutes)
1. As **Layla**: Buy or subscribe, send a request. Raise a ticket.
2. As **Omar**: Waiting for me, approve it. Open Control panel.
3. As **Farah**: approve the same request.
4. As **Ahmed**: approve it, choose a payment method. Open Finance and confirm a payment.
5. As **Omar**: Finance, attach an invoice and mark it paid. Then delete something and restore it from Trash.
6. Switch language with the button at the top (English / العربية).

## Notes
- The portal is private to you. Other people open their own Codespace from the same button.
- Data lives only in your Codespace. Stop or delete it any time: **github.com/codespaces**.
- If the page shows an error after the Codespace was asleep, open the terminal and run: `bash .devcontainer/start.sh`
