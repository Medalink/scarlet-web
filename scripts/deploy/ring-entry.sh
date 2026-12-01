#!/bin/sh
# The only thing the flow ring's key may run on the app droplet. `bin/deploy ring-key` installs this file as
# /usr/local/sbin/scarlet-deploy-entry (owned by root; it is not in deploy/, the folder a release replaces) and makes it the
# forced command of the ring's line in ~ops/.ssh/authorized_keys2, so that key gets no shell. It takes one of the
# verbs below and nothing else: the key can roll out an image, install the files a rollout reads, add map art, roll back
# and read status. It cannot change any other file or reach the database host. `install` makes the key as strong as `ops` on this
# droplet, because a rollout runs deploy/rollout.sh as `ops` (docs/HOSTING.md, "Deploy ring").
#
#   lock | unlock     take or free the deploy lock bin/deploy uses; unlock frees only a lock this entry took
#   registry          start the loopback image registry when it is down
#   pull <release>    take scarlet-web-app:<release> from the loopback registry
#   install <release> <sha256>
#                     replace deploy/rollout.sh, dc, compose.yaml, compose.redis-vpc.yaml and nginx/ with the plain tar
#                     on stdin, the copies of <release>'s commit, whose sha256 is the second word. Only under the ring's
#                     own lock once no rollout runs, only those names as plain files of 1 MiB together, and only when
#                     both scripts parse, docker compose accepts the stack and the nginx that serves accepts the
#                     configuration; a refusal changes nothing. state/ring-installs.log keeps one line each
#   rollout <release> deploy/rollout.sh <release>
#   rollback          deploy/rollout.sh --rollback
#   release           the release that serves
#   sums              sha256 of every file under deploy/, to compare with a commit
#   mapsums           sha256 of every file under maps/, to compare with the art store on medaware
#   artkinds          the kinds of file `maps` takes, as json|png|..., so scripts/deploy/art.sh keeps a file this entry
#                     would refuse out of the art store
#   maps <sha256>     add the plain tar on stdin, whose sha256 is the word, to maps/ (scripts/deploy/art.sh sends it).
#                     Only .json, .png, .webp and .bin files under plain folder names, $art_limit bytes at most, and only while
#                     maps/ holds no symbolic link; a refusal before the unpacking changes nothing. It never deletes a
#                     file. state/ring-maps.log keeps one line each
#   status            the containers and the release file
set -euf
cd /srv/scarlet-web
set -- ${SSH_ORIGINAL_COMMAND:-}
verb=${1:-}
release=${2:-}
digest=${3:-}
lock=state/deploy.lock
registry=127.0.0.1:5077
stage=deploy.ring
pack=state/rollout-files.tar
pack_limit=1048576
art=maps
art_pack=state/art.tar
art_limit=536870912
art_kinds='json|png|webp|bin'
art_file='^[.](/[A-Za-z0-9][A-Za-z0-9._-]*)+[.]('$art_kinds')$'
installable='^(rollout[.]sh|dc|compose[.]yaml|compose[.]redis-vpc[.]yaml|nginx/?|nginx/[A-Za-z0-9][A-Za-z0-9._-]*)$'

words() { [ "$1" -eq "$2" ] || { echo "ring: $verb takes $(($2 - 1)) argument(s)" >&2; exit 2; }; }
a_release() { printf '%s' "$release" | grep -Eq '^[0-9a-f]{12}$' || { echo "ring: a release is 12 hex digits" >&2; exit 2; }; }
refuse() {
  echo "ring: install refused: $1" >&2
  rm -rf $stage $pack $pack.names
  exit 1
}
refuse_art() {
  echo "ring: maps refused: $1" >&2
  rm -f $art_pack $art_pack.names
  exit 1
}

case "$verb" in
  lock)
    words $# 1
    mkdir -p state
    if [ -d $lock ]; then
      taken_at=$(cat $lock/at 2>/dev/null || true)
      case "$taken_at" in '' | *[!0-9]*) taken_at=$(stat -c %Y $lock) ;; esac
      [ $(($(date +%s) - taken_at)) -le 2400 ] || rm -rf $lock
    fi
    mkdir $lock 2>/dev/null || { echo "ring: another deploy holds the lock" >&2; exit 75; }
    date +%s > $lock/at
    echo ring > $lock/by
    ;;
  unlock)
    words $# 1
    [ "$(cat $lock/by 2>/dev/null)" != ring ] || rm -rf $lock
    ;;
  registry)
    words $# 1
    curl -sf -o /dev/null http://$registry/v2/ || deploy/dc up -d --no-deps --wait registry >&2
    ;;
  pull)
    words $# 2
    a_release
    docker pull -q $registry/scarlet-web-app:$release > /dev/null
    docker tag $registry/scarlet-web-app:$release scarlet-web-app:$release
    docker rmi $registry/scarlet-web-app:$release > /dev/null
    ;;
  install)
    words $# 3
    a_release
    printf '%s' "$digest" | grep -Eq '^[0-9a-f]{64}$' || { echo "ring: install takes a release and the sha256 of the archive" >&2; exit 2; }
    exec 9> state/rollout.lock
    flock -w 300 9 || { echo "ring: install refused: a rollout or another install ran for 5 minutes" >&2; exit 1; }
    [ "$(cat $lock/by 2>/dev/null)" = ring ] || { echo "ring: install refused: the ring does not hold the deploy lock" >&2; exit 1; }
    [ -d deploy/nginx ] || [ ! -d deploy/nginx.old ] || mv deploy/nginx.old deploy/nginx
    rm -rf $stage $pack $pack.names
    head -c $((pack_limit + 1)) > $pack
    [ "$(wc -c < $pack)" -le $pack_limit ] || refuse "the archive is larger than $pack_limit bytes"
    [ "$(sha256sum < $pack | cut -c1-64)" = "$digest" ] || refuse "the archive is not the one the ring sent"
    [ "$(dd if=$pack bs=1 skip=257 count=5 2>/dev/null)" = ustar ] || refuse "stdin is not a plain tar archive"
    dd if=$pack bs=1 count=100 2>/dev/null | tr -d '\0' | grep -Eq "$installable" || refuse "stdin is not a plain tar archive"
    tar -tf $pack > $pack.names 2>/dev/null || refuse "stdin is not a plain tar archive"
    members=$(wc -l < $pack.names)
    [ "$(grep -Ec "$installable" $pack.names)" = "$members" ] || refuse "a rollout does not read $(grep -Ev "$installable" $pack.names | head -n 1)"
    [ "$(tar --numeric-owner -tvf $pack | grep -c '^[-d]')" = "$members" ] || refuse "a member is not a plain file or folder"
    [ "$(tar --numeric-owner -tvf $pack | awk '{ bytes += $3 } END { printf "%d", bytes }')" -le $pack_limit ] || refuse "the files are larger than $pack_limit bytes"
    mkdir $stage
    tar -C $stage --no-same-owner --no-same-permissions -xf $pack || refuse "the archive did not unpack"
    chmod -R u=rwX,go=rX $stage
    for needed in rollout.sh dc compose.yaml nginx/nginx.conf; do
      [ -f $stage/$needed ] || refuse "$needed is missing"
    done
    chmod 755 $stage/rollout.sh $stage/dc
    sh -n $stage/rollout.sh || refuse "rollout.sh does not parse"
    sh -n $stage/dc || refuse "dc does not parse"
    set -- -f $stage/compose.yaml --env-file .env --env-file release.env
    if [ -s state/redis-vpc.env ]; then
      [ -f $stage/compose.redis-vpc.yaml ] || refuse "compose.redis-vpc.yaml is missing and this host uses it"
      set -- -f $stage/compose.yaml -f $stage/compose.redis-vpc.yaml --env-file .env --env-file release.env --env-file state/redis-vpc.env
    fi
    docker compose "$@" config -q >&2 || refuse "docker compose does not accept the stack"
    serving_nginx=$(docker inspect -f '{{.Image}}' scarlet-web-web-1) || refuse "no nginx runs here to test the configuration with"
    docker run --rm --network none --entrypoint nginx \
      -v "$PWD/$stage/nginx:/etc/nginx/scarlet:ro" -v "$PWD/state:/etc/nginx/state:ro" -v "$PWD/tls:/etc/nginx/tls:ro" \
      "$serving_nginx" -t -c /etc/nginx/scarlet/nginx.conf >&2 || refuse "nginx does not accept the configuration"
    for name in rollout.sh dc compose.yaml compose.redis-vpc.yaml; do
      if [ -f $stage/$name ]; then mv $stage/$name deploy/$name; else rm -f deploy/$name; fi
    done
    rm -rf deploy/nginx.old
    [ ! -d deploy/nginx ] || mv deploy/nginx deploy/nginx.old
    mv $stage/nginx deploy/nginx
    rm -rf deploy/nginx.old $stage $pack $pack.names
    printf '%s %s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$release" "$digest" >> state/ring-installs.log
    echo "ring: installed the rollout files of $release"
    ;;
  rollout)
    words $# 2
    a_release
    exec deploy/rollout.sh "$release"
    ;;
  rollback)
    words $# 1
    exec deploy/rollout.sh --rollback
    ;;
  release)
    words $# 1
    sed -n 's/^SCARLET_RELEASE=//p' release.env | tail -n 1
    ;;
  sums)
    words $# 1
    cd deploy
    set +f
    find . -type f | LC_ALL=C sort | xargs sha256sum
    ;;
  mapsums)
    words $# 1
    [ -d $art ] || exit 0
    cd $art
    find . -type f -print0 | LC_ALL=C sort -z | xargs -0 -r sha256sum
    ;;
  artkinds)
    words $# 1
    printf '%s\n' "$art_kinds"
    ;;
  maps)
    words $# 2
    printf '%s' "$2" | grep -Eq '^[0-9a-f]{64}$' || { echo "ring: maps takes the sha256 of the archive" >&2; exit 2; }
    mkdir -p state
    exec 9> state/maps.lock
    flock -w 300 9 || { echo "ring: maps refused: another copy of the art ran for 5 minutes" >&2; exit 1; }
    rm -f $art_pack $art_pack.names
    head -c $((art_limit + 1)) > $art_pack
    [ "$(wc -c < $art_pack)" -le $art_limit ] || refuse_art "the archive is larger than $art_limit bytes"
    [ "$(sha256sum < $art_pack | cut -c1-64)" = "$2" ] || refuse_art "the archive is not the one that was sent"
    [ "$(dd if=$art_pack bs=1 skip=257 count=5 2>/dev/null)" = ustar ] || refuse_art "stdin is not a plain tar archive"
    dd if=$art_pack bs=1 count=100 2>/dev/null | tr -d '\0' | grep -Eq "$art_file" || refuse_art "stdin is not a plain tar archive"
    tar -tf $art_pack > $art_pack.names 2>/dev/null || refuse_art "stdin is not a plain tar archive"
    members=$(wc -l < $art_pack.names)
    [ "$members" -gt 0 ] || refuse_art "the archive is empty"
    [ "$(grep -Ec "$art_file" $art_pack.names)" = "$members" ] || refuse_art "$(grep -Ev "$art_file" $art_pack.names | head -n 1) is not map art"
    [ "$(tar --numeric-owner -tvf $art_pack | grep -c '^-')" = "$members" ] || refuse_art "a member is not a plain file"
    [ "$(tar --numeric-owner -tvf $art_pack | awk '{ bytes += $3 } END { printf "%d", bytes }')" -le $art_limit ] || refuse_art "the files are larger than $art_limit bytes"
    mkdir -p $art
    [ ! -L $art ] || refuse_art "maps/ is a symbolic link"
    [ -z "$(find $art -type l | head -n 1)" ] || refuse_art "maps/ holds a symbolic link"
    tar -C $art --no-same-owner --no-same-permissions -xf $art_pack || refuse_art "the archive did not unpack"
    chmod -R a+rX $art
    rm -f $art_pack $art_pack.names
    printf '%s %s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$2" "$members" >> state/ring-maps.log
    echo "ring: added $members art files"
    ;;
  status)
    words $# 1
    deploy/dc ps
    cat release.env
    ;;
  *)
    echo "ring: this key runs lock, unlock, registry, pull, install, rollout, rollback, release, sums, mapsums, artkinds, maps and status only" >&2
    exit 2
    ;;
esac
