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

##### 1. View Nextcloud Application Logs:
* **Nextcloud AIO (Docker):**
  ```bash
  sudo tail -f /srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/data/nextcloud.log
  ```
* **Bare Metal (Default path):**
  ```bash
  sudo tail -f /var/www/nextcloud/data/nextcloud.log
  ```

##### 2. Database Inspection:
Our application stores data in the `oc_dctistaff_activities` table.

* **Nextcloud AIO (PostgreSQL):**
  Access the interactive PostgreSQL console:
  ```bash
  sudo docker exec -it nextcloud-aio-database psql -U nextcloud -d nextcloud_database
  ```
  Query all activities or specific columns:
  ```sql
  -- List the tables to verify
  \dt *dctistaff*
  -- Query user activities
  SELECT id, user_id, activity_name, type, day, start_time, duration_hours FROM oc_dctistaff_activities;
  ```
  Or run a one-off query without entering the console:
  ```bash
  sudo docker exec nextcloud-aio-database psql -U nextcloud -d nextcloud_database -c "SELECT * FROM oc_dctistaff_activities LIMIT 10;"
  ```

* **Bare Metal (MySQL / MariaDB):**
  Access the interactive MySQL console:
  ```bash
  mysql -u root -p
  ```
  Or run a direct query (assuming the Nextcloud database is called `nextcloud`):
  ```bash
  mysql -u root -p -e "SELECT * FROM nextcloud.oc_dctistaff_activities LIMIT 10;"
  ```

* **Bare Metal (PostgreSQL):**
  ```bash
  psql -U nextcloud -d nextcloud -c "SELECT * FROM oc_dctistaff_activities LIMIT 10;"
  ```

##### 3. Nextcloud OCC Debugging Commands:
* **Nextcloud AIO (Docker):**
  ```bash
  # List all enabled/disabled applications
  sudo docker exec --user www-data nextcloud-aio-nextcloud php occ app:list
  # Check app configuration
  sudo docker exec --user www-data nextcloud-aio-nextcloud php occ config:list
  ```
* **Bare Metal:**
  ```bash
  # List all enabled/disabled applications
  sudo -u www-data php /var/www/nextcloud/occ app:list
  # Check app configuration
  sudo -u www-data php /var/www/nextcloud/occ config:list
  ```

#### Extra info:
- Ideal format for timetable data entries, for optimal data extraction:
*[Numele Disciplinei] ([Tip Activitate]) [Nume Profesor], [Alte detalii/Ziua/Săptămâna]sala [Nume Sală]*
- Some examples:
*Introducere in Programare (c) Popescu Ion, sapt 1-7, sala A101*
*Baze de Date (s) Ionescu Maria sala SPM101*
*Sisteme de Operare (curs) Munteanu Vasile, luni 10-12 sala P14*