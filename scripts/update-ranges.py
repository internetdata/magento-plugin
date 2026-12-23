#!/usr/bin/env python3
"""Writes Model/Ranges.php from what Cloudflare and Fastly publish today: python3 scripts/update-ranges.py"""
import datetime
import json
import pathlib
import textwrap
import urllib.request


def fetch(url):
    with urllib.request.urlopen(urllib.request.Request(url, headers={'User-Agent': 'curl/8'}), timeout=30) as reply:
        return reply.read().decode()


def block(name, doc, ranges):
    lines = textwrap.wrap(', '.join(f"'{one}'" for one in ranges) + ',', 112)
    return f'    /** {doc} */\n    public const {name} = [\n' + '\n'.join(f'        {line}' for line in lines) + '\n    ];\n'


cloudflare = fetch('https://www.cloudflare.com/ips-v4').split() + fetch('https://www.cloudflare.com/ips-v6').split()
fastly = json.loads(fetch('https://api.fastly.com/public-ip-list'))
fastly = fastly['addresses'] + fastly['ipv6_addresses']
assert len(cloudflare) > 10 and len(fastly) > 10

target = pathlib.Path(__file__).parent.parent / 'Model' / 'Ranges.php'
target.write_text(f'''<?php

declare(strict_types=1);

namespace InternetData\\OrderCheck\\Model;

/**
 * Addresses their operators publish as their own proxies', written by scripts/update-ranges.py on
 * {datetime.date.today()}. Edit that, never this.
 */
class Ranges
{{
{block('CLOUDFLARE', "Cloudflare's, from cloudflare.com/ips.", cloudflare)}
{block('FASTLY', "Fastly's, from api.fastly.com/public-ip-list. Adobe Commerce Cloud's stores stand behind them.", fastly)}}}
''')
