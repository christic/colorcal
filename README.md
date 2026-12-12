# Color Calendar

Each area has its own calendar. Each color sends the call to its own destination.

On the phone system, log in as root and paste this. It downloads Color Calendar, installs it, and signs it with the A+ Communications key when that key is already on the box. `status=129` means it is signed.

```bash
curl -fsSL -o /root/colorcal-1.0.12.tgz "https://github.com/christic/colorcal/releases/download/1.0.12/colorcal-1.0.12.tgz" && rm -rf /tmp/colorcal-new && mkdir /tmp/colorcal-new && tar -xzf /root/colorcal-1.0.12.tgz -C /tmp/colorcal-new && test -f /tmp/colorcal-new/colorcal/module.xml && rm -rf /var/www/html/admin/modules/colorcal && mv /tmp/colorcal-new/colorcal /var/www/html/admin/modules/colorcal && fwconsole ma install colorcal && fwconsole reload && export PATH="/root/bin:$PATH" && KEY=$(gpg --list-secret-keys --with-colons | awk -F: '$1=="sec"{id=$5} $1=="uid" && $0 ~ /A\+ Communications/ {print id; exit}') && if [ -z "$KEY" ]; then echo "Installed. This box does not have the A+ Communications key, so it is not signed yet."; else php /usr/src/devtools/sign.php /var/www/html/admin/modules/colorcal --local "$KEY" && chmod 644 /var/www/html/admin/modules/colorcal/module.sig /etc/freepbx.secure/colorcal.sig && php -r 'include "/etc/freepbx.conf"; $r = module_functions::create()->updateSignature("colorcal"); echo "status=".$r["status"]."\n";'; fi
```
