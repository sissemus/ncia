export default {
    namespaced: true,
    state: {
        showModal: false,
    },
    mutations: {
        setShowModal(state, value) {
            state.showModal = value
        },
    },
    actions: {
        setShowModal({commit}, value) {
            commit('setShowModal', value)
        },
    },
    getters: {
        getShowModal(state) {
            return state.showModal
        },
    }
}
