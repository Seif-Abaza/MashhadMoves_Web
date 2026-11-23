# Local development CA

`mkcert-rootCA.pem` is the **public** root certificate of the development CA
created by `mkcert` on this machine. It contains no private key. The studio
bundles it so Python `requests` (which uses its own certifi bundle instead of
the operating-system trust store) can verify the HTTPS endpoints served with a
mkcert certificate:

- `https://192.168.1.7/public/api/...` (Laravel producer API)
- `https://192.168.1.7/vp-ipfs/...` (public IPFS gateway)

Override at runtime with `VP_CA_BUNDLE=/path/to/ca.pem` (or the standard
`REQUESTS_CA_BUNDLE` / `SSL_CERT_FILE` variables). For a production deployment,
replace this file with the real CA or set `VP_CA_BUNDLE`; do not ship the local
development CA to end users.
