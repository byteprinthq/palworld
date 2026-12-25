import './styles.css';
import { definePterodactylExtension, http } from '@pterodactyl/sdk';
import { useSuspenseQuery } from '@tanstack/react-query';
import { answered, hereQuery } from './here';
import { useOpen, useSaid } from './plans';

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('main', () => import('./Page'), {
            visible: function useVisible({ server }) {
                const open = useOpen('palworld', server);
                const uuid = server?.attributes.uuid;
                const said = useSaid<{ fits: boolean }>('palworld', uuid);
                // Only the panel knows which eggs the owner chose. Mostly it has said so with the server; if not it is asked, and this entry and page wait.
                const { data } = useSuspenseQuery(
                    hereQuery(open && !said ? uuid : undefined, async () => answered<{ fits: boolean }>((await http.get(`/api/client/servers/${uuid}/extensions/palworld/here`)).data))
                );
                return open && (said ?? data).fits;
            },
        });
    },
});
