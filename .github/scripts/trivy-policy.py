import collections
import json
import sys
from pathlib import Path


raw_path, artifact_path = map(Path, sys.argv[1:])
report = json.loads(raw_path.read_text(encoding='utf-8'))
results = report['Results']
if (
    report['SchemaVersion'] != 2
    or report['ArtifactType'] != 'container_image'
    or not any(result.get('Class') == 'os-pkgs' and result.get('Packages') for result in results)
):
    sys.exit('Rapport Trivy incomplet ou incompatible.')

# The image config and secret excerpts can contain credentials. Keep the image
# identity, package inventory and all findings, with the sensitive values removed.
report['Metadata'].pop('ImageConfig', None)
counts = collections.Counter()
blocking = []
secret_count = 0
for result in results:
    for secret in result.get('Secrets') or []:
        secret.pop('Code', None)
        secret.pop('Match', None)
        secret_count += 1

    for finding in result.get('Vulnerabilities') or []:
        severity = finding['Severity']
        if severity not in {'UNKNOWN', 'LOW', 'MEDIUM', 'HIGH', 'CRITICAL'}:
            sys.exit('Sévérité Trivy inconnue dans le rapport.')
        fixed_version = finding.get('FixedVersion', '').strip()
        fix_available = bool(fixed_version) or finding.get('Status') == 'fixed'
        counts[severity, fix_available] += 1
        if fix_available and severity in {'HIGH', 'CRITICAL'}:
            blocking.append(finding)

artifact_path.write_text(json.dumps(report, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')

print('Sévérité     Total   Avec correctif')
for severity in ('CRITICAL', 'HIGH', 'MEDIUM', 'LOW', 'UNKNOWN'):
    with_fix = counts[severity, True]
    print(f'{severity:10} {with_fix + counts[severity, False]:7} {with_fix:15}')

for finding in blocking:
    print(f"{finding['Severity']} {finding['VulnerabilityID']} {finding['PkgName']} "
          f"{finding['InstalledVersion']} → {finding.get('FixedVersion') or 'version à vérifier'}")
print(f'Secrets détectés en image ou en configuration = {secret_count}')
if blocking or secret_count:
    sys.exit('Publication bloquée par les résultats Trivy.')
