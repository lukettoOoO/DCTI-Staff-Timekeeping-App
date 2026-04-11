## Resources

### Nextcloud documentation for developers:

- General documentation and tutorials: https://nextcloud.com/developer
- Technical documentation: https://docs.nextcloud.com/server/latest/developer_manual

### Help for developers:

- Official community chat: https://cloud.nextcloud.com/call/xs25tz5y
- Official community forum: https://help.nextcloud.com/c/dev/11

#### Enabling debug mode:
- For seeing plugin changes immediately
- `config.php` can be found in the nextcloud docker volumes `/volumes/nextcloud_aio_nextcloud/_data/config/config.php`
- Line `'debug' => true` needs to be added to `$CONFIG` array

#### Development environment:
- I am using Nextcloud AIO instance using Docker
- After creating a skeleton app at https://apps.nextcloud.com/developer/apps/generate, the template app has to be copied in a directory in `/custom_apps/timekeeping_app` (for example) - in my case, the `/custom_apps` directory can be found in the Docker volumes directory: `/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/custom_apps` but this depends on the Nextcloud instance running on the system (used this tutorial for info: https://cloud.nextcloud.com/s/iyNGp8ryWxc7Efa?dir=/2%20Develop%20your%20first%20Hello%20World%20app&editing=false&openfile=true)

#### Useful commands:
- Nextcloud logs command for debugging: `sudo tail -f /srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/data/nextcloud.log`

#### Extra info:
- Ideal format for timetable data entries, for optimal data extraction:
*[Numele Disciplinei] ([Tip Activitate]) [Nume Profesor], [Alte detalii/Ziua/Săptămâna]sala [Nume Sală]*
- Some examples:
*Introducere in Programare (c) Popescu Ion, sapt 1-7, sala A101*
*Baze de Date (s) Ionescu Maria sala SPM101*
*Sisteme de Operare (curs) Munteanu Vasile, luni 10-12 sala P14*